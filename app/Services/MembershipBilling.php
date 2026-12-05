<?php
namespace App\Services;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class MembershipBilling{
    public const EVENTS=['invoice.paid','invoice.payment_succeeded','invoice.payment_failed','invoice.payment_action_required','invoice.voided','invoice.marked_uncollectible'];
    public function __construct(private StripeTest $stripe){}
    private function check(bool $ok,string $message):void{if(!$ok)throw new \RuntimeException($message);}
    // Signed events identify a candidate invoice; the API is the authority for
    // status and amounts. Never record cash or allocate royalties from a webhook body.
    public function refresh(string $id):void{
        $this->check(preg_match('/^in_[A-Za-z0-9_]{1,240}$/D',$id)===1,'Invalid invoice ID.');
        // A shared cache lock orders concurrent snapshots for the same invoice.
        // No database transaction is held across provider requests.
        Cache::lock('pv-invoice:'.$id,90)->block(5,function()use($id){
            $i=$this->stripe->call('GET','/invoices/'.$id);
            $this->check(($i['id']??null)===$id&&($i['livemode']??null)===false&&($i['object']??null)==='invoice','Invoice response mismatch.');
            $sub=$i['parent']['subscription_details']['subscription']??null;
            if(($i['parent']['type']??null)!=='subscription_details'||!is_string($sub))return; // other Stripe invoices are outside this ledger
            $this->check(preg_match('/^sub_[A-Za-z0-9]+$/D',$sub)===1,'Invalid subscription identity.');
            $s=$this->stripe->call('GET','/subscriptions/'.$sub);
            $this->check(($s['id']??null)===$sub&&($s['livemode']??null)===false,'Subscription response mismatch.');
            $orderId=$s['metadata']['order_id']??null;
            if(!is_string($orderId)||!Str::isUuid($orderId))return;
            $order=DB::table('commerce_orders')->where('id',$orderId)->where('kind','pass')->first();
            if(!$order)return;
            // Initial invoice can arrive before checkout.session.completed. Return
            // a retryable error instead of losing its accounting record.
            $this->check($order->status==='paid','Subscription checkout is not yet reconciled.');
            $customer=$s['customer']??null;
            $this->check(is_string($customer)&&preg_match('/^cus_[A-Za-z0-9]+$/D',$customer)===1&&($i['customer']??null)===$customer&&($i['currency']??null)==='usd','Invoice customer or currency mismatch.');
            $items=$s['items']['data']??[];$item=$items[0]??[];
            $this->check(count($items)===1&&($item['quantity']??null)===1&&($item['price']['unit_amount']??null)===Commerce::PASS&&($item['price']['currency']??null)==='usd'&&($item['price']['recurring']['interval']??null)==='month'&&($item['price']['recurring']['interval_count']??null)===1,'Unexpected subscription pricing.');
            $status=$i['status']??null;$reason=$i['billing_reason']??null;
            $this->check(in_array($status,['open','paid','void','uncollectible'],true)&&in_array($reason,['subscription_create','subscription_cycle','subscription_update','subscription_threshold','subscription'],true),'Unsupported invoice state.');
            foreach(['amount_due','amount_paid','amount_remaining','attempt_count','created'] as $field)$this->check(is_int($i[$field]??null)&&$i[$field]>=0,'Invalid invoice amount or timestamp.');
            $paid=$i['status_transitions']['paid_at']??null;
            $this->check($status!=='paid'||(is_int($paid)&&$paid>0&&$i['amount_remaining']===0),'Paid invoice does not reconcile.');
            DB::transaction(function()use($order,$sub,$customer,$i,$status,$reason,$paid,$id){
                PaymentReview::lock();
                $o=DB::table('commerce_orders')->where('id',$order->id)->lockForUpdate()->first();
                $this->check($o&&$o->status==='paid'&&$o->kind==='pass','Order changed.');
                if($o->subscription_id===null){
                    $m=DB::table('stream_memberships')->where('user_id',$o->user_id)->where('subscription_id',$sub)->where('customer_id',$customer)->first();
                    $this->check($m!==null,'Historical subscription identity not verified.');
                    DB::table('commerce_orders')->where('id',$o->id)->update(['subscription_id'=>$sub]);
                }else $this->check($o->subscription_id===$sub,'Subscription belongs to another order.');
                $old=DB::table('membership_invoices')->where('id',$id)->lockForUpdate()->first();
                if($old){
                    $this->check($old->order_id===$o->id&&$old->subscription_id===$sub,'Invoice identity conflict.');
                    // Stripe paid/void invoices are terminal; don't replace them
                    // with stale open snapshots or count paid events twice.
                    if(in_array($old->status,['paid','void'],true)&&$old->status!==$status)return;
                }
                $values=['order_id'=>$o->id,'user_id'=>$o->user_id,'subscription_id'=>$sub,'status'=>$status,'billing_reason'=>$reason,'amount_due'=>$i['amount_due'],'amount_paid'=>$i['amount_paid'],'amount_remaining'=>$i['amount_remaining'],'attempt_count'=>$i['attempt_count'],'issued_at'=>Carbon::createFromTimestampUTC($i['created']),'paid_at'=>is_int($paid)&&$paid>0?Carbon::createFromTimestampUTC($paid):null,'updated_at'=>now()];
                if($old)DB::table('membership_invoices')->where('id',$id)->update($values);
                else DB::table('membership_invoices')->insert(['id'=>$id,'created_at'=>now()]+$values);
            });
        });
    }
}
