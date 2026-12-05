<?php
namespace App\Http\Controllers;
use App\Services\{Checkout,StripeTest,LabelSecurity};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
final class PaymentRecoveryController
{
    private function guard(Request $r):void{
        $u=$r->user();
        abort_unless($u?->role==='owner'&&$u->mfa_secret&&$r->session()->get('mfa_verified')===[$u->id,$u->mfa_version],403);
    }
    public function index(Request $r){
        $this->guard($r);
        $orders=DB::table('commerce_orders')->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('created_at')->paginate(30,['id','kind','status','subtotal_cents','total_cents','stripe_session','created_at']);
        return LabelSecurity::privatePage(Inertia::render('PaymentRecovery',['orders'=>$orders,'ready'=>StripeTest::configured(),'reviews'=>DB::table('payment_reviews')->orderByDesc('id')->paginate(30,['id','event_id','event_type','provider_object_id','payment_intent','order_id','created_at','resolved_at','resolution'],'reviews_page')->withQueryString()]),$r);
    }
    public function refund(Request $r,int $id,\App\Services\WalletRefundReconciliation $service){
        $this->guard($r);LabelSecurity::password($r);
        try{$cents=$service->reconcile($id,$r->user()->id);}
        catch(ValidationException $e){throw $e;}
        catch(\Throwable $e){throw ValidationException::withMessages(['refund'=>'Refund verification failed. Payment hold retained.']);}
        return back()->with('status','Verified wallet refund history. '.$cents.' cents debited from test credits.');
    }
    public function reconcile(Request $r,string $id,Checkout $checkout){
        $this->guard($r);LabelSecurity::password($r);
        abort_unless(StripeTest::configured(),503,'Test checkout is not configured.');
        $v=$r->validate(['session'=>'nullable|string|max:255|regex:/^cs_test_[A-Za-z0-9]+$/D']);
        $order=DB::table('commerce_orders')->where('id',$id)->first();
        abort_unless($order&&$order->status==='pending',409);
        $sid=$order->stripe_session??($v['session']??null);
        if(!$sid||($order->stripe_session&&isset($v['session'])&&$v['session']!==$sid))throw ValidationException::withMessages(['session'=>'Provide the matching Stripe test Checkout Session ID.']);
        try{$checkout->reconcile($sid,null,$id);}
        catch(ValidationException $e){throw $e;}
        catch(\Throwable $e){throw ValidationException::withMessages(['session'=>'Stripe reconciliation failed. No manual credit or stock adjustment was applied.']);}
        $status=DB::table('commerce_orders')->where('id',$id)->value('status');
        LabelSecurity::audit($r,'commerce.test_reconciliation_checked',$id);
        return back()->with('status','Verified order state: '.$status.'. Pending orders require further review in Stripe.');
    }
}
