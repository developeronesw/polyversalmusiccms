<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Services\{Commerce,Checkout,StripeTest,MediaStorage,MediaDelivery,PublicMusic};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
final class CommerceController
{
    public function account(Request $r){
        $u=$r->user();$wallet=DB::table('wallets')->where('user_id',$u->id)->value('balance_cents')??0;
        $purchases=PublicMusic::tracks()->join('music_purchases as b','b.track_id','=','t.id')->where('b.user_id',$u->id)->get(['t.id','t.title','a.name as artist','b.license_terms']);
        $orders=DB::table('commerce_orders')->where('user_id',$u->id)->orderByDesc('created_at')->limit(30)->get(['id','kind','status','subtotal_cents','total_cents','created_at']);
        return Inertia::render('Commerce',['site'=>Setting::read('site',[]),'enabled'=>Commerce::enabled(),'checkoutReady'=>StripeTest::configured(),'verified'=>$u->hasVerifiedEmail(),'balance'=>$wallet,'paymentHeld'=>\App\Services\PaymentReview::held($u->id),'pass'=>Commerce::pass($u->id),'membership'=>DB::table('stream_memberships')->where('user_id',$u->id)->exists(),'purchases'=>$purchases,'orders'=>$orders,'invoices'=>DB::table('membership_invoices')->where('user_id',$u->id)->orderByDesc('issued_at')->limit(30)->get(['id','status','billing_reason','amount_due','amount_paid','amount_remaining','issued_at']),'ledger'=>DB::table('wallet_entries')->where('user_id',$u->id)->orderByDesc('id')->limit(30)->get(['amount_cents','kind','created_at'])]);
    }
    public function unlock(Request $r){$v=$r->validate(['scope'=>'required|in:track,album','id'=>'required|integer|min:1']);Commerce::unlock($r->user(),$v['scope'],$v['id']);return back()->with('status','Full streaming access unlocked.');}
    public function buy(Request $r){$v=$r->validate(['scope'=>'required|in:track,album','id'=>'required|integer|min:1','expected_cents'=>'required|integer|min:1|max:100000','license_hash'=>'nullable|string|size:64']);Commerce::purchase($r->user(),$v['scope'],$v['id'],$v['expected_cents'],$v['license_hash']??null);return back()->with('status','Music added to your library.');}
    public function checkout(Request $r,Checkout $c){$v=$r->validate(['kind'=>'required|in:wallet,pass,merch','amount'=>'nullable|integer']);return Inertia::location($c->begin($r->user(),$v['kind'],(int)($v['amount']??0)));}
    public function returned(Request $r,Checkout $c){$v=$r->validate(['order'=>'required|uuid']);$o=DB::table('commerce_orders')->where('id',$v['order'])->where('user_id',$r->user()->id)->first();abort_unless($o,404);if($o->stripe_session)$c->reconcile($o->stripe_session,$r->user()->id);return redirect('/commerce')->with('status','Checkout status refreshed. Payment must be verified before fulfillment.');}
    public function portal(Request $r,Checkout $c){return Inertia::location($c->portal($r->user()));}
    public function webhook(Request $r,StripeTest $stripe,Checkout $c){
        $e=$stripe->event($r->getContent(),(string)$r->header('Stripe-Signature'));$o=$e['data']['object']??[];$type=$e['type']??'';
        if(in_array($type,['checkout.session.completed','checkout.session.expired','checkout.session.async_payment_succeeded'],true))$c->reconcile((string)($o['id']??''));
        elseif(in_array($type,\App\Services\PaymentReview::EVENTS,true))\App\Services\PaymentReview::record($e);
        elseif(in_array($type,\App\Services\MembershipBilling::EVENTS,true))app(\App\Services\MembershipBilling::class)->refresh((string)($o['id']??''));
        elseif(in_array($type,['customer.subscription.updated','customer.subscription.deleted'],true))$c->subscription((string)($o['id']??''));
        return response()->json(['received'=>true]);
    }
    public function stream(Request $r,int $id,MediaStorage $storage){
        $t=Commerce::track($id);abort_unless($t&&$t->stream_id,404);abort_unless(Commerce::allows($r->user(),$t),403);
        $asset=DB::table('media_assets')->where('id',$t->stream_id)->where('artist_id',$t->artist_id)->where('kind','audio_stream')->where('mime','audio/mpeg')->first();abort_unless($asset,404);
        return MediaDelivery::respond($r,$storage,$asset);
    }
    public function download(Request $r,int $id,MediaStorage $storage){
        $t=Commerce::track($id);abort_unless($t,404);abort_unless(Commerce::owns($r->user()->id,$id),403);
        $asset=DB::table('media_assets')->where('id',$t->master_id)->where('artist_id',$t->artist_id)->where('kind','audio_master')->first();abort_unless($asset,404);
        return MediaDelivery::respond($r,$storage,$asset,true);
    }
}
