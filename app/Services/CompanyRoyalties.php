<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class CompanyRoyalties{
    // Owner-approved company-funded allocations. Not automatic distribution of subscription receipts.
    private static function guard():void{abort_unless(Commerce::enabled()&&config('polyversal.label_alpha'),403);}
    public static function budget(string $month,int $amount,int $actor):int{
        self::guard();
        return DB::transaction(function()use($month,$amount,$actor){
            PaymentReview::lock();PaymentReview::assertSettlementClear();
            if($amount<1||$amount>100000000||DB::table('company_royalty_pools')->where('month',$month)->exists())throw ValidationException::withMessages(['month'=>'Invalid budget or a budget already exists for this month.']);
            return DB::table('company_royalty_pools')->insertGetId(['month'=>$month,'budget_cents'=>$amount,'recorded_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
        });
    }
    public static function allocate(int $pool,int $artist,int $amount,int $actor):void{
        self::guard();
        DB::transaction(function()use($pool,$artist,$amount,$actor){
            PaymentReview::lock();PaymentReview::assertSettlementClear();
            $p=DB::table('company_royalty_pools')->where('id',$pool)->lockForUpdate()->first();abort_unless($p,404);
            abort_unless(DB::table('artists')->where('id',$artist)->lockForUpdate()->first(),404);
            $source='company_pool:'.$pool.':'.$artist;
            if(DB::table('royalty_entries')->where('source',$source)->exists())throw ValidationException::withMessages(['amount_cents'=>'Artist already has an allocation in this pool.']);
            $allocated=(int)DB::table('royalty_entries')->where('kind','membership_company')->where('source','like','company_pool:'.$pool.':%')->sum('amount_cents');
            if($amount<1||$amount>(int)$p->budget_cents-$allocated)throw ValidationException::withMessages(['amount_cents'=>'Allocation exceeds remaining approved company budget.']);
            DB::table('royalty_entries')->insert(['artist_id'=>$artist,'source'=>$source,'kind'=>'membership_company','gross_cents'=>$amount,'rate_bps'=>10000,'amount_cents'=>$amount,'recorded_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
        });
    }
    public static function pools(){
        return DB::table('company_royalty_pools as p')->select('p.id','p.month','p.budget_cents')->selectSub(fn($q)=>$q->from('royalty_entries as r')->selectRaw('coalesce(sum(r.amount_cents),0)')->where('r.kind','membership_company')->whereRaw("r.source like concat('company_pool:', p.id, ':%')"),'allocated_cents')->orderByDesc('p.month')->limit(24)->get();
    }
}
