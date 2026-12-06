<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WalletRefundReconciliation
{
    private const TYPES=['charge.refunded','refund.created','refund.updated','refund.failed'];
    public function __construct(private StripeTest $stripe){}
    private function require(bool $condition,string $message):void{
        if(!$condition)throw ValidationException::withMessages(['refund'=>$message]);
    }
    // Read-only provider requests. Never initiate refunds or invent adjustments.
    public function reconcile(int $reviewId,int $actor):int{
        $this->require(StripeTest::configured(),'Stripe test checkout is not configured.');
        $review=DB::table('payment_reviews')->where('id',$reviewId)->first();
        $this->require($review!==null&&$review->resolved_at===null&&in_array($review->event_type,self::TYPES,true),'Choose an unresolved wallet refund review.');
        $pi=$review->payment_intent;
        $this->require(is_string($pi)&&preg_match('/^pi_[A-Za-z0-9_]+$/D',$pi)===1,'Missing payment intent; manual review required.');
        $order=DB::table('commerce_orders')->where('payment_intent',$pi)->where('kind','wallet')->where('status','paid')->first();
        $this->require($order!==null,'No matching paid wallet order.');
        // Snapshot event IDs before network I/O. New arrivals stay pending.
        $events=DB::table('payment_reviews')->where('payment_intent',$pi)->whereNull('resolved_at')->get();
        $this->require($events->isNotEmpty()&&$events->count()<=200,'Too many unresolved events; manual review required.');
        foreach($events as $event)$this->require(in_array($event->event_type,self::TYPES,true),'Dispute events require separate reconciliation.');
        $intent=$this->stripe->call('GET','/payment_intents/'.$pi);
        $chargeId=$intent['latest_charge']??null;
        $this->require(($intent['id']??null)===$pi&&($intent['livemode']??null)===false&&($intent['status']??null)==='succeeded'&&($intent['currency']??null)==='usd'&&($intent['amount_received']??null)===(int)$order->subtotal_cents&&is_string($chargeId)&&preg_match('/^ch_[A-Za-z0-9_]+$/D',$chargeId)===1,'Payment intent does not match the local wallet order.');
        $charge=$this->stripe->call('GET','/charges/'.$chargeId);
        $this->require(($charge['id']??null)===$chargeId&&($charge['livemode']??null)===false&&($charge['payment_intent']??null)===$pi&&($charge['currency']??null)==='usd'&&($charge['paid']??null)===true&&($charge['captured']??null)===true&&($charge['disputed']??null)===false&&($charge['amount_captured']??null)===(int)$order->subtotal_cents,'Charge mismatch or disputed charge.');
        $list=$this->stripe->call('GET','/refunds',['charge'=>$chargeId,'limit'=>100]);
        $this->require(($list['object']??null)==='list'&&($list['has_more']??null)===false&&is_array($list['data']??null)&&count($list['data'])<=100,'Refund history incomplete; manual review required.');
        $refunds=[];$sum=0;
        foreach($list['data'] as $refund){
            $id=$refund['id']??null;$amount=$refund['amount']??null;$status=$refund['status']??null;
            $this->require(is_string($id)&&preg_match('/^re_[A-Za-z0-9_]{1,170}$/D',$id)===1&&!isset($refunds[$id])&&($refund['charge']??null)===$chargeId&&($refund['payment_intent']??null)===$pi&&($refund['currency']??null)==='usd'&&is_int($amount)&&$amount>0&&$amount<=(int)$order->subtotal_cents&&in_array($status,['succeeded','failed','canceled'],true),'Refund history contains an unverified or nonterminal refund.');
            $refunds[$id]=['amount'=>$amount,'status'=>$status];
            if($status==='succeeded')$sum+=$amount;
        }
        $this->require($sum===(int)($charge['amount_refunded']??-1)&&$sum<=(int)$order->subtotal_cents,'Refund totals do not reconcile.');
        foreach($events as $event)$this->require($event->event_type==='charge.refunded'?$event->provider_object_id===$chargeId:isset($refunds[$event->provider_object_id]),'An event does not match the verified refund history.');
        return DB::transaction(function()use($order,$pi,$events,$refunds,$actor,$sum){
            PaymentReview::lock();
            $wallet=Commerce::wallet($order->user_id);
            $locked=DB::table('commerce_orders')->where('id',$order->id)->lockForUpdate()->first();
            $this->require($locked&&$locked->kind==='wallet'&&$locked->status==='paid'&&$locked->payment_intent===$pi&&(int)$locked->subtotal_cents===(int)$order->subtotal_cents,'Order changed during reconciliation.');
            $this->require(!DB::table('wallet_disputes')->where('order_id',$order->id)->exists()&&!DB::table('stripe_dispute_actions')->where('order_id',$order->id)->where('status','pending')->exists(),'Refund overlaps a recorded dispute or pending dispute operation. Hold retained for separate reconciliation.');
            $funding=DB::table('wallet_entries')->where('reference','stripe:'.$order->id)->first();
            $this->require($funding&&(int)$funding->user_id===(int)$order->user_id&&$funding->kind==='topup'&&(int)$funding->amount_cents===(int)$order->subtotal_cents,'Original funding ledger entry does not match.');
            $this->require(!DB::table('payment_reviews')->where('payment_intent',$pi)->whereNull('resolved_at')->whereNotIn('event_type',self::TYPES)->exists(),'A dispute arrived during reconciliation.');
            $old=DB::table('wallet_refunds')->where('order_id',$order->id)->get();
            foreach($old as $r)$this->require(isset($refunds[$r->refund_id])&&$refunds[$r->refund_id]['status']==='succeeded'&&$refunds[$r->refund_id]['amount']===(int)$r->amount_cents,'Previously reconciled refund changed.');
            $due=0;
            foreach($refunds as $id=>$refund){
                $existing=DB::table('wallet_refunds')->where('refund_id',$id)->first();
                if($existing){
                    $this->require($existing->order_id===$order->id&&(int)$existing->amount_cents===$refund['amount']&&$refund['status']==='succeeded','Refund ID or amount conflicts with the ledger.');
                }elseif($refund['status']==='succeeded')$due+=$refund['amount'];
            }
            $this->require((int)$wallet->balance_cents >= $due,'Insufficient remaining wallet credits. Hold retained; consumed credits require separate accounting.');
            foreach($refunds as $id=>$refund){
                if($refund['status']!=='succeeded'||DB::table('wallet_refunds')->where('refund_id',$id)->exists())continue;
                Commerce::entry($order->user_id,-$refund['amount'],'refund:'.$id,'wallet_refund');
                DB::table('wallet_refunds')->insert(['refund_id'=>$id,'order_id'=>$order->id,'amount_cents'=>$refund['amount'],'recorded_by'=>$actor,'created_at'=>now()]);
            }
            $this->require((int)DB::table('wallet_refunds')->where('order_id',$order->id)->sum('amount_cents')===$sum,'Recorded refund totals do not reconcile.');
            DB::table('payment_reviews')->whereIn('id',$events->pluck('id'))->whereNull('resolved_at')->update(['resolved_at'=>now(),'resolved_by'=>$actor,'resolution'=>'wallet_refunds_verified']);
            DB::table('audit_events')->insert(['user_id'=>$actor,'event'=>'commerce.wallet_refunds_reconciled','details'=>json_encode(['record'=>$order->id,'debited_cents'=>$due],JSON_THROW_ON_ERROR),'created_at'=>now()]);
            return $due;
        });
    }
}
