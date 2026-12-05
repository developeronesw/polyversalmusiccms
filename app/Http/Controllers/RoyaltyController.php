<?php
namespace App\Http\Controllers;
use App\Services\{CatalogAccess,LabelSecurity as Guard,RoyaltyAccounting};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
final class RoyaltyController
{
    public function index(Request $r){
        Guard::mfa($r);$owner=$r->is('admin/*');if($owner)Guard::owner($r);
        $q=CatalogAccess::artists($r->user(),$owner);
        $artists=(clone $q)->orderBy('name')->paginate(30,['id','name']);
        $selected=(int)$r->query('artist',0);$a=$selected?(clone $q)->where('id',$selected)->first(['id','name']):null;
        if($selected)abort_unless($a,404);
        $summary=$a?RoyaltyAccounting::totals($a->id):null;
        $entries=$a?DB::table('royalty_entries')->where('artist_id',$a->id)->orderByDesc('id')->paginate(50,['id','kind','gross_cents','rate_bps','amount_cents','created_at'],'entries_page')->withQueryString():null;
        $payouts=$a?DB::table('label_payouts')->where('artist_id',$a->id)->orderByDesc('created_at')->limit(50)->get(['id','amount_cents','status','created_at','payment_reference','settled_at']):[];
        $totals=null;
        if($owner){
            $totals=['wallet_spend'=>(int)DB::table('wallet_entries')->whereIn('kind',['stream_track','stream_album','purchase_track','purchase_album'])->where('amount_cents','<',0)->sum('amount_cents')*-1,
                'merch_subtotal'=>(int)DB::table('commerce_orders')->where('kind','merch')->whereIn('status',['paid','fulfilled'])->sum('subtotal_cents'),
                'initial_subscription_orders'=>(int)DB::table('commerce_orders')->where('kind','pass')->where('status','paid')->sum('subtotal_cents'),
                'wallet_topups'=>(int)DB::table('wallet_entries')->where('kind','topup')->sum('amount_cents'),
                'royalty_accrued'=>(int)DB::table('royalty_entries')->sum('amount_cents')];
        }
        return Guard::privatePage(Inertia::render('Royalties',['owner'=>$owner,'artists'=>$artists,'selected'=>$a,'summary'=>$summary,'entries'=>$entries,'payouts'=>$payouts,'totals'=>$totals,'pools'=>$owner?\App\Services\CompanyRoyalties::pools():[]]),$r);
    }
    public function pool(Request $r){
        Guard::owner($r);Guard::password($r);
        $v=$r->validate(['month'=>'required|date_format:Y-m','budget_cents'=>'required|integer|min:1|max:100000000','confirmed'=>'required|accepted']);
        $month=Carbon::createFromFormat('!Y-m',$v['month'],'UTC')->startOfMonth();
        abort_unless($month->lt(now('UTC')->startOfMonth()),422,'Choose a closed month.');
        DB::transaction(function()use($r,$v,$month){$id=\App\Services\CompanyRoyalties::budget($month->toDateString(),(int)$v['budget_cents'],$r->user()->id);Guard::audit($r,'royalty.company_test_budget',$id);});
        return back()->with('status','Company test royalty budget recorded.');
    }
    public function allocate(Request $r,int $id){
        Guard::owner($r);Guard::password($r);
        $v=$r->validate(['pool_id'=>'required|integer|min:1','amount_cents'=>'required|integer|min:1|max:100000000','confirmed'=>'required|accepted']);
        DB::transaction(function()use($r,$v,$id){\App\Services\CompanyRoyalties::allocate((int)$v['pool_id'],$id,(int)$v['amount_cents'],$r->user()->id);Guard::audit($r,'royalty.company_test_allocation',$id);});
        return back()->with('status','Company-funded test allocation posted. No funds transferred.');
    }
    public function post(Request $r,int $id){
        Guard::owner($r);Guard::password($r);
        $v=$r->validate(['rate_bps'=>'required|integer|min:0|max:10000','from'=>'required|date_format:Y-m-d','until'=>'required|date_format:Y-m-d|after:from|before_or_equal:today','confirmed'=>'required|accepted']);
        $start=Carbon::parse($v['from'],'UTC');$end=Carbon::parse($v['until'],'UTC');
        abort_unless($start->diffInDays($end)<=366,422);
        $n=DB::transaction(function()use($r,$id,$v,$start,$end){$n=RoyaltyAccounting::post($id,$r->user()->id,(int)$v['rate_bps'],$start->toDateTimeString(),$end->toDateTimeString());Guard::audit($r,'royalty.test_posted',$id);return $n;});
        return back()->with('status',$n.' test royalty entries recorded. Repeat to process further unposted records.');
    }
    public function reserve(Request $r,int $id){
        Guard::owner($r);Guard::password($r);
        $v=$r->validate(['amount_cents'=>'required|integer|min:1|max:100000000','confirmed'=>'required|accepted']);
        DB::transaction(function()use($r,$id,$v){$p=RoyaltyAccounting::reserve($id,$r->user()->id,(int)$v['amount_cents']);Guard::audit($r,'payout.test_reserved',$p);});
        return back()->with('status','Test payout reserved. No money transferred.');
    }
    public function finish(Request $r,string $id){
        Guard::owner($r);Guard::password($r);$v=$r->validate(['status'=>'required|in:settled_test,canceled','payment_reference'=>'nullable|string|max:120|regex:/^[A-Za-z0-9._:-]+$/D','confirmed'=>'required|accepted']);
        DB::transaction(function()use($r,$id,$v){RoyaltyAccounting::finish($id,$v['status'],$r->user()->id,$v['payment_reference']??null);Guard::audit($r,'payout.test_'.$v['status'],$id);});
        return back()->with('status','Test payout updated. No money transferred.');
    }
}
