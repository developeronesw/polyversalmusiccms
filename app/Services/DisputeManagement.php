<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class DisputeManagement{
    public function __construct(private StripeTest $stripe){}
    private function check(bool $ok,string $message):void{if(!$ok)throw ValidationException::withMessages(['dispute'=>$message]);}
    private function lookup(int $review):array{
        $this->check(StripeTest::configured(),'Configure test payments first.');
        $v=DB::table('payment_reviews')->where('id',$review)->first();
        $this->check($v&&str_starts_with($v->event_type,'charge.dispute.')&&preg_match('/^du_[A-Za-z0-9_]+$/D',$v->provider_object_id)===1&&is_string($v->payment_intent),'Dispute does not match a known payment intent.');
        $o=DB::table('commerce_orders')->where('payment_intent',$v->payment_intent)->whereIn('status',['paid','fulfilled'])->first();
        $this->check($o!==null,'Dispute order not matched.');
        $d=$this->stripe->call('GET','/disputes/'.$v->provider_object_id);
        $this->check(($d['id']??null)===$v->provider_object_id&&($d['livemode']??null)===false&&($d['payment_intent']??null)===$o->payment_intent&&($d['currency']??null)==='usd'&&is_int($d['amount']??null)&&$d['amount']>0&&$d['amount']<=(int)$o->total_cents&&is_string($d['charge']??null)&&preg_match('/^ch_[A-Za-z0-9_]+$/D',$d['charge'])===1,'Stripe dispute does not match local order.');
        $c=$this->stripe->call('GET','/charges/'.$d['charge']);
        $this->check(($c['id']??null)===$d['charge']&&($c['livemode']??null)===false&&($c['payment_intent']??null)===$o->payment_intent&&($c['currency']??null)==='usd'&&($c['paid']??null)===true&&($c['captured']??null)===true&&($c['amount_captured']??null)===(int)$o->total_cents,'Disputed charge does not match original payment.');
        return [$v,$o,$d,$c];
    }
    public function action(int $review,string $action,string $evidence,int $actor):void{
        [$v,$o,$d]=$this->lookup($review);
        $this->check(in_array($action,['submit','accept'],true),'Unknown dispute action.');
        $this->check($v->resolved_at===null,'Dispute already reconciled.');
        $this->check($action==='accept'?$evidence==='':trim($evidence)!==''&&strlen($evidence)<=20000,'Supply truthful evidence for submission only.');
        // No evidence text stored in local audit or operation records. Retrying a
        // pending submission requires exactly the same text and action.
        $hash=hash('sha256',$action."\0".$evidence);
        $op=DB::transaction(function()use($v,$o,$d,$action,$hash,$actor){
            PaymentReview::lock();
            $existing=DB::table('stripe_dispute_actions')->where('dispute_id',$d['id'])->lockForUpdate()->first();
            if($existing){
                $this->check($existing->status==='pending'&&$existing->action===$action&&hash_equals($existing->payload_hash,$hash)&&Carbon::parse($existing->created_at)->gt(now()->subHours(20)),'Existing action must be verified; do not submit a second response.');
                return $existing->id;
            }
            $this->check(($d['status']??null)==='needs_response'&&($d['evidence_details']['past_due']??true)===false&&is_int($d['evidence_details']['due_by']??null)&&$d['evidence_details']['due_by']>time(),'Dispute is not open for response.');
            $this->check(($d['evidence_details']['submission_count']??-1)===0,'A response already exists at Stripe.');
            $id=(string)Str::uuid();
            DB::table('stripe_dispute_actions')->insert(['id'=>$id,'dispute_id'=>$d['id'],'order_id'=>$o->id,'actor_id'=>$actor,'action'=>$action,'payload_hash'=>$hash,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            return $id;
        });
        $path='/disputes/'.$d['id'].($action==='accept'?'/close':'');
        $data=$action==='accept'?[]:['evidence'=>['uncategorized_text'=>$evidence],'submit'=>'true'];
        $r=$this->stripe->call('POST',$path,$data,'pv-dispute-'.$op);
        $this->check(($r['id']??null)===$d['id']&&($r['livemode']??null)===false&&($r['payment_intent']??null)===$o->payment_intent&&($r['amount']??null)===$d['amount']&&($r['currency']??null)==='usd'&&($action==='accept'?($r['status']??null)==='lost':in_array($r['status']??null,['under_review','won','lost'],true)),'Stripe response not confirmed. Original operation retained.');
        DB::transaction(function()use($op,$actor){
            PaymentReview::lock();
            if(DB::table('stripe_dispute_actions')->where('id',$op)->where('status','pending')->update(['status'=>'received','updated_at'=>now()]))
                DB::table('audit_events')->insert(['user_id'=>$actor,'event'=>'commerce.test_dispute_action_received','details'=>json_encode(['record'=>$op],JSON_THROW_ON_ERROR),'created_at'=>now()]);
        });
    }
    public function settle(int $review,int $actor):int{
        // Snapshot only the events already observed before the provider reads.
        $seed=DB::table('payment_reviews')->where('id',$review)->first();
        $this->check($seed!==null,'No dispute review.');
        $events=DB::table('payment_reviews')->where('provider_object_id',$seed->provider_object_id)->whereNull('resolved_at')->where('event_type','like','charge.dispute.%')->pluck('id');
        $this->check($events->isNotEmpty()&&$events->count()<=200,'No eligible unresolved dispute events.');
        [$v,$o,$d,$c]=$this->lookup($review);
        $outcome=$d['status']??null;
        $this->check(in_array($outcome,['won','lost'],true),'Dispute outcome is not final.');
        $this->check($o->kind==='wallet'&&$o->status==='paid','Membership and merchandise chargebacks require separate reconciliation.');
        // Only nonoverlapping original-wallet funding disputes. Never count a
        // Stripe balance movement twice or guess how consumed credits were spent.
        $this->check(($c['amount_refunded']??null)===0,'Overlapping refund and dispute require separate accounting.');
        return DB::transaction(function()use($o,$d,$outcome,$events,$actor){
            PaymentReview::lock();
            $locked=DB::table('commerce_orders')->where('id',$o->id)->lockForUpdate()->first();
            $this->check($locked&&$locked->status==='paid'&&$locked->kind==='wallet'&&$locked->payment_intent===$o->payment_intent&&(int)$locked->subtotal_cents===(int)$o->subtotal_cents,'Order changed during settlement.');
            $this->check(!DB::table('wallet_refunds')->where('order_id',$o->id)->exists()&&!DB::table('stripe_operations')->where('order_id',$o->id)->where('status','pending')->exists(),'Refund overlap or pending operation.');
            $this->check(!DB::table('payment_reviews')->where('payment_intent',$o->payment_intent)->whereNull('resolved_at')->where('provider_object_id','!=',$d['id'])->exists(),'Other payment reviews remain unresolved.');
            $original=DB::table('wallet_entries')->where('reference','stripe:'.$o->id)->first();
            $this->check($original&&(int)$original->user_id===(int)$o->user_id&&$original->kind==='topup'&&(int)$original->amount_cents===(int)$o->subtotal_cents,'Original funding ledger does not match.');
            $debit=$outcome==='lost'?$d['amount']:0;
            $previous=DB::table('wallet_disputes')->where('dispute_id',$d['id'])->first();
            if($previous){
                $this->check($previous->order_id===$o->id&&$previous->outcome===$outcome&&(int)$previous->amount_cents===$d['amount']&&(int)$previous->debited_cents===$debit,'Previously recorded outcome changed.');
                $debit=0;
            }else{
                $other=(int)DB::table('wallet_disputes')->where('order_id',$o->id)->sum('debited_cents');
                $wallet=Commerce::wallet($o->user_id);
                $this->check($other+$debit<=(int)$o->subtotal_cents&&(int)$wallet->balance_cents >= $debit,'Consumed credits or overlapping disputes require separate accounting.');
                if($debit)Commerce::entry($o->user_id,-$debit,'dispute:'.$d['id'],'wallet_dispute');
                DB::table('wallet_disputes')->insert(['dispute_id'=>$d['id'],'order_id'=>$o->id,'amount_cents'=>$d['amount'],'outcome'=>$outcome,'debited_cents'=>$debit,'recorded_by'=>$actor,'created_at'=>now()]);
            }
            DB::table('payment_reviews')->whereIn('id',$events)->whereNull('resolved_at')->update(['resolved_at'=>now(),'resolved_by'=>$actor,'resolution'=>'wallet_dispute_'.$outcome]);
            DB::table('stripe_dispute_actions')->where('dispute_id',$d['id'])->where('status','pending')->update(['status'=>'outcome_verified','updated_at'=>now()]);
            DB::table('audit_events')->insert(['user_id'=>$actor,'event'=>'commerce.test_dispute_reconciled','details'=>json_encode(['record'=>$d['id'],'outcome'=>$outcome,'debited_cents'=>$debit],JSON_THROW_ON_ERROR),'created_at'=>now()]);
            return $debit;
        });
    }
}
