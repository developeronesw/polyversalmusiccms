<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;
final class CentralPayments
{
    public function __construct(private StripeTest $stripe){}
    private function check(bool $ok,string $message):void{if(!$ok)throw ValidationException::withMessages(['operation'=>$message]);}
    // Only this application's verified paid wallet orders can be refunded here.
    // A durable request reserves the operation before calling Stripe; unknown
    // outcomes keep holds in place. Reuse the same key only inside 20 hours.
    public function requestRefund(string $orderId,int $amount,int $actor):string{
        $this->check(StripeTest::configured(),'Configure test payments first.');
        $id=DB::transaction(function()use($orderId,$amount,$actor){
            PaymentReview::lock();
            $o=DB::table('commerce_orders')->where('id',$orderId)->lockForUpdate()->first();
            $this->check($o&&$o->kind==='wallet'&&$o->status==='paid'&&is_string($o->payment_intent)&&preg_match('/^pi_[A-Za-z0-9_]+$/D',$o->payment_intent)===1,'No eligible paid wallet order.');
            $this->check(!DB::table('stripe_operations')->where('order_id',$orderId)->where('status','pending')->exists(),'A request is already pending. Retry the existing operation.');
            PaymentReview::assertUserClear($o->user_id);
            $this->check(!DB::table('wallet_disputes')->where('order_id',$orderId)->exists()&&!DB::table('stripe_dispute_actions')->where('order_id',$orderId)->where('status','pending')->exists(),'Refund overlaps a dispute; separate reconciliation required.');
            $w=Commerce::wallet($o->user_id);
            $prior=(int)DB::table('wallet_refunds')->where('order_id',$orderId)->sum('amount_cents');
            $this->check($amount>0&&$amount<=(int)$o->subtotal_cents-$prior&&$amount<=(int)$w->balance_cents,'Refund exceeds remaining payment or available wallet credits.');
            $funding=DB::table('wallet_entries')->where('reference','stripe:'.$orderId)->first();
            $this->check($funding&&(int)$funding->user_id===(int)$o->user_id&&(int)$funding->amount_cents===(int)$o->subtotal_cents&&$funding->kind==='topup','Funding ledger mismatch.');
            $id=(string)Str::uuid();
            DB::table('stripe_operations')->insert(['id'=>$id,'order_id'=>$orderId,'actor_id'=>$actor,'kind'=>'wallet_refund','amount_cents'=>$amount,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            return $id;
        });
        $this->execute($id);
        return $id;
    }
    public function execute(string $id):void{
        $this->check(StripeTest::configured(),'Configure test payments first.');
        $op=DB::table('stripe_operations')->where('id',$id)->first();
        $this->check($op&&$op->kind==='wallet_refund'&&$op->status==='pending','No pending refund operation.');
        $this->check(Carbon::parse($op->created_at)->gt(now()->subHours(20)),'Retry window closed. Verify the outcome with Stripe support; do not create another refund.');
        $o=DB::table('commerce_orders')->where('id',$op->order_id)->first();
        $this->check($o&&$o->kind==='wallet'&&$o->status==='paid','Order no longer eligible.');
        $this->check(!DB::table('wallet_disputes')->where('order_id',$o->id)->exists()&&!DB::table('stripe_dispute_actions')->where('order_id',$o->id)->where('status','pending')->exists(),'Refund overlaps a dispute; retain pending operation for review.');
        $pi=$o->payment_intent;
        $intent=$this->stripe->call('GET','/payment_intents/'.$pi);
        $cid=$intent['latest_charge']??null;
        $this->check(($intent['id']??null)===$pi&&($intent['livemode']??null)===false&&($intent['status']??null)==='succeeded'&&($intent['currency']??null)==='usd'&&($intent['amount_received']??null)===(int)$o->subtotal_cents&&is_string($cid)&&preg_match('/^ch_[A-Za-z0-9_]+$/D',$cid)===1,'Provider payment mismatch.');
        $charge=$this->stripe->call('GET','/charges/'.$cid);
        $this->check(($charge['id']??null)===$cid&&($charge['payment_intent']??null)===$pi&&($charge['livemode']??null)===false&&($charge['currency']??null)==='usd'&&($charge['paid']??null)===true&&($charge['captured']??null)===true&&($charge['disputed']??null)===false&&($charge['amount_captured']??null)===(int)$o->subtotal_cents,'Charge mismatch or dispute.');
        // Stripe enforces the remaining refundable amount. Same idempotency
        // key and parameters on retries, even if the original call succeeded.
        $r=$this->stripe->call('POST','/refunds',['payment_intent'=>$pi,'amount'=>(int)$op->amount_cents,'metadata'=>['polyversal_operation'=>$id,'order_id'=>$o->id]],'pv-refund-'.$id);
        $rid=$r['id']??null;
        $this->check(is_string($rid)&&preg_match('/^re_[A-Za-z0-9_]{1,170}$/D',$rid)===1&&($r['payment_intent']??null)===$pi&&($r['charge']??null)===$cid&&($r['currency']??null)==='usd'&&($r['amount']??null)===(int)$op->amount_cents&&in_array($r['status']??null,['pending','requires_action','succeeded','failed','canceled'],true),'Refund response not verified; request remains pending.');
        DB::transaction(function()use($id,$o,$pi,$rid){
            PaymentReview::lock();
            $op=DB::table('stripe_operations')->where('id',$id)->lockForUpdate()->first();
            if(!$op||$op->status!=='pending')return;
            // Insert a local review before releasing the operation hold. The
            // actual signed webhook adds its own deduplicated review later.
            DB::table('payment_reviews')->insertOrIgnore(['event_id'=>'local_refund_'.$id,'event_type'=>'refund.created','provider_object_id'=>$rid,'payment_intent'=>$pi,'order_id'=>$o->id,'user_id'=>$o->user_id,'order_kind'=>'wallet','created_at'=>now()]);
            DB::table('stripe_operations')->where('id',$id)->update(['provider_id'=>$rid,'status'=>'received','updated_at'=>now()]);
            DB::table('audit_events')->insert(['user_id'=>$op->actor_id,'event'=>'commerce.test_refund_received','details'=>json_encode(['record'=>$id,'provider_id'=>$rid],JSON_THROW_ON_ERROR),'created_at'=>now()]);
        });
    }
    // All reports are provider-account scoped, not local artist or wallet balances.
    public function summary():array{
        $b=$this->stripe->call('GET','/balance');
        $this->check(($b['livemode']??null)===false&&is_array($b['available']??null)&&is_array($b['pending']??null),'Invalid test balance response.');
        $sum=function(array $rows):int{$n=0;foreach($rows as $r)if(($r['currency']??null)==='usd'&&is_int($r['amount']??null))$n+=$r['amount'];return $n;};
        $list=$this->stripe->call('GET','/balance_transactions',['limit'=>20]);
        $this->check(($list['object']??null)==='list'&&is_array($list['data']??null),'Invalid transaction history.');
        $rows=[];
        foreach($list['data'] as $r){
            if(($r['currency']??null)!=='usd'||!is_string($r['id']??null)||!is_int($r['amount']??null)||!is_int($r['fee']??null)||!is_int($r['net']??null)||!is_int($r['created']??null))continue;
            $rows[]=['id'=>$r['id'],'type'=>(string)($r['type']??''),'amount'=>$r['amount'],'fee'=>$r['fee'],'net'=>$r['net'],'created'=>gmdate('Y-m-d H:i:s',$r['created'])];
        }
        return ['available'=>$sum($b['available']),'pending'=>$sum($b['pending']),'transactions'=>$rows,'as_of'=>now('UTC')->toIso8601String()];
    }
    public function dispute(int $review):array{
        $v=DB::table('payment_reviews')->where('id',$review)->first();
        $this->check($v&&str_starts_with($v->event_type,'charge.dispute.')&&preg_match('/^du_[A-Za-z0-9_]+$/D',$v->provider_object_id)===1,'No valid dispute event.');
        $d=$this->stripe->call('GET','/disputes/'.$v->provider_object_id);
        $this->check(($d['id']??null)===$v->provider_object_id&&($d['livemode']??null)===false&&($d['payment_intent']??null)===$v->payment_intent&&is_int($d['amount']??null)&&($d['currency']??null)==='usd','Dispute response does not match.');
        return ['id'=>$d['id'],'status'=>(string)($d['status']??''),'amount'=>$d['amount'],'reason'=>(string)($d['reason']??''),'due_by'=>is_int($d['evidence_details']['due_by']??null)?gmdate('Y-m-d H:i:s',$d['evidence_details']['due_by']):null];
    }
}
