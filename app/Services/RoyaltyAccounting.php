<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
final class RoyaltyAccounting
{
    // Test-only accounting, no external payout capability.
    public static function totals(int $artist):array {
        $earned=(int)DB::table('royalty_entries')->where('artist_id',$artist)->sum('amount_cents');
        $pending=(int)DB::table('label_payouts')->where('artist_id',$artist)->where('status','reserved')->sum('amount_cents');
        $settled=(int)DB::table('label_payouts')->where('artist_id',$artist)->where('status','settled_test')->sum('amount_cents');
        return ['earned'=>$earned,'reserved'=>$pending,'settled'=>$settled,'available'=>$earned-$pending-$settled];
    }
    public static function post(int $artist,int $actor,int $rate,string $from,string $until):int {
        abort_unless(Commerce::enabled()&&config('polyversal.label_alpha'),403);
        return DB::transaction(function()use($artist,$actor,$rate,$from,$until){
            PaymentReview::lock();PaymentReview::assertSettlementClear();
            abort_unless(DB::table('artists')->where('id',$artist)->lockForUpdate()->first(),404);
            $n=0;
            $wallet=DB::table('wallet_entries as w')->where('w.artist_id',$artist)->where('w.amount_cents','<',0)->whereIn('w.kind',['stream_track','stream_album','purchase_track','purchase_album'])->where('w.created_at','>=',$from)->where('w.created_at','<',$until)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('royalty_entries as r')->whereRaw("r.source = concat('wallet:', w.id)"))->orderBy('w.id')->limit(200)->get();
            foreach($wallet as $w){
                $gross=-(int)$w->amount_cents;
                self::add($artist,$actor,$rate,'wallet:'.$w->id,$w->kind,$gross);$n++;
            }
            // Orders may contain multiple artists. Attribute only that artist's merchandise subtotal,
            // not tax, shipping, top-ups or subscription revenue. Each immutable line is unique.
            $orders=DB::table('commerce_orders as o')->where('o.kind','merch')->whereIn('o.status',['paid','fulfilled'])->where('o.created_at','>=',$from)->where('o.created_at','<',$until)
                ->whereRaw("exists (select 1 from json_array_elements(o.items) with ordinality as line(item, ordinal) where (line.item->>'artist_id')::bigint = ? and not exists (select 1 from royalty_entries r where r.source = concat('merch:',o.id,':',line.ordinal - 1)))",[$artist])
                ->orderBy('o.created_at')->orderBy('o.id')->limit(100)->get(['o.id','o.items']);
            foreach($orders as $o)foreach(json_decode($o->items,true,32,JSON_THROW_ON_ERROR) as $i=>$line){
                if((int)$line['artist_id']!==$artist)continue;
                $ref='merch:'.$o->id.':'.$i;
                if(DB::table('royalty_entries')->where('source',$ref)->exists())continue;
                $gross=(int)$line['unit_cents']*(int)$line['quantity'];
                self::add($artist,$actor,$rate,$ref,'merch',$gross);$n++;
            }
            return $n;
        });
    }
    private static function add(int $artist,int $actor,int $rate,string $source,string $kind,int $gross):void{
        DB::table('royalty_entries')->insert(['artist_id'=>$artist,'source'=>$source,'kind'=>$kind,'gross_cents'=>$gross,'rate_bps'=>$rate,'amount_cents'=>LabelRules::royalty($gross,$rate),'recorded_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
    }
    public static function reserve(int $artist,int $actor,int $amount):string{
        abort_unless(Commerce::enabled()&&config('polyversal.label_alpha'),403);
        return DB::transaction(function()use($artist,$actor,$amount){
            PaymentReview::lock();PaymentReview::assertSettlementClear();
            abort_unless(DB::table('artists')->where('id',$artist)->lockForUpdate()->first(),404);
            if($amount<1||self::totals($artist)['available']<$amount)throw ValidationException::withMessages(['amount_cents'=>'Insufficient unreserved test earnings.']);
            $id=(string)Str::uuid();
            DB::table('label_payouts')->insert(['id'=>$id,'artist_id'=>$artist,'created_by'=>$actor,'amount_cents'=>$amount,'status'=>'reserved','created_at'=>now(),'updated_at'=>now()]);
            return $id;
        });
    }
    public static function finish(string $id,string $status,?int $actor=null,?string $reference=null):void{
        abort_unless(Commerce::enabled()&&config('polyversal.label_alpha'),403);
        abort_unless(in_array($status,['settled_test','canceled'],true),422);
        DB::transaction(function()use($id,$status,$actor,$reference){
            PaymentReview::lock();if($status==='settled_test')PaymentReview::assertSettlementClear();
            $p=DB::table('label_payouts')->where('id',$id)->first();abort_unless($p,404);
            abort_unless(DB::table('artists')->where('id',$p->artist_id)->lockForUpdate()->first(),404);
            if($reference!==null&&($status!=='settled_test'||DB::table('label_payouts')->where('payment_reference',$reference)->exists()))throw ValidationException::withMessages(['payment_reference'=>'Reference already recorded or invalid for this status.']);
            $changes=['status'=>$status,'updated_at'=>now()];
            if($status==='settled_test')$changes+=['payment_reference'=>$reference,'settled_by'=>$actor,'settled_at'=>now()];
            abort_unless(DB::table('label_payouts')->where('id',$id)->where('status','reserved')->update($changes),409);
        });
    }
}
