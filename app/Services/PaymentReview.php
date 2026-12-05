<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class PaymentReview
{
    // These events require reconciliation of actual money, not guessed ledger reversals.
    public const EVENTS=['charge.refunded','charge.dispute.created','charge.dispute.updated','charge.dispute.closed','charge.dispute.funds_withdrawn','charge.dispute.funds_reinstated','refund.created','refund.updated','refund.failed'];
    // Serialize the short financial DB transitions with the review inbox. Never hold
    // this transaction lock across a provider network call.
    public static function lock():void {DB::select('select pg_advisory_xact_lock(1946725001)');}
    public static function record(array $event):void{
        $type=$event['type']??null;
        if(!in_array($type,self::EVENTS,true))return;
        $id=$event['id']??null;$o=$event['data']['object']??null;
        abort_unless(($event['livemode']??null)===false&&is_string($id)&&preg_match('/^evt_[A-Za-z0-9_]{1,240}$/D',$id)&&is_array($o),400);
        $object=$o['id']??null;
        abort_unless(is_string($object)&&preg_match('/^(?:ch|dp|re)_[A-Za-z0-9_]{1,240}$/D',$object),400);
        $pi=$o['payment_intent']??null;
        if(!is_string($pi)||!preg_match('/^pi_[A-Za-z0-9_]{1,240}$/D',$pi))$pi=null;
        DB::transaction(function()use($id,$type,$object,$pi){
            self::lock();
            $order=$pi?DB::table('commerce_orders')->where('payment_intent',$pi)->first(['id','user_id','kind']):null;
            DB::table('payment_reviews')->insertOrIgnore(['event_id'=>$id,'event_type'=>$type,'provider_object_id'=>$object,'payment_intent'=>$pi,'order_id'=>$order?->id,'user_id'=>$order?->user_id,'order_kind'=>$order?->kind,'created_at'=>now()]);
        });
    }
    // No automatic clearing on a closed dispute: it does not establish that all
    // credits, entitlements, invoices and royalty allocations have been corrected.
    public static function pending():bool{return DB::table('payment_reviews')->exists();}
    public static function held(int $user):bool{
        return DB::table('payment_reviews as v')->where(function($q)use($user){
            $q->where(fn($s)=>$s->where('v.user_id',$user)->whereIn('v.order_kind',['wallet','pass']))
              ->orWhereExists(fn($s)=>$s->selectRaw('1')->from('commerce_orders as o')->whereColumn('o.payment_intent','v.payment_intent')->where('o.user_id',$user)->whereIn('o.kind',['wallet','pass']));
        })->exists();
    }
    public static function assertUserClear(int $user):void{
        if(self::held($user))throw ValidationException::withMessages(['wallet'=>'Payment under review. Contact the label before making further purchases.']);
    }
    public static function assertSettlementClear():void{
        if(self::pending())throw ValidationException::withMessages(['payment_review'=>'Settlement and fulfillment paused: Stripe payment reviews require financial reconciliation.']);
    }
}
