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
        $orders=DB::table('commerce_orders')->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('created_at')->paginate(30,['id','kind','status','subtotal_cents','total_cents','stripe_session','payment_intent','created_at']);
        return LabelSecurity::privatePage(Inertia::render('PaymentRecovery',['operations'=>DB::table('stripe_operations')->orderByDesc('created_at')->limit(50)->get(['id','order_id','amount_cents','status','provider_id','created_at']),'integrity'=>\App\Services\FinancialIntegrity::checks(),'local'=>['wallet_credits'=>(int)DB::table('wallets')->sum('balance_cents'),'royalties_accrued'=>(int)DB::table('royalty_entries')->sum('amount_cents'),'refunds_reconciled'=>(int)DB::table('wallet_refunds')->sum('amount_cents')],'orders'=>$orders,'ready'=>StripeTest::configured(),'reviews'=>DB::table('payment_reviews')->orderByDesc('id')->paginate(30,['id','event_id','event_type','provider_object_id','payment_intent','order_id','created_at','resolved_at','resolution'],'reviews_page')->withQueryString()]),$r);
    }
    public function invoices(Request $r){
        $this->guard($r);
        return LabelSecurity::privatePage(Inertia::render('MembershipInvoices',['invoices'=>DB::table('membership_invoices')->orderByDesc('issued_at')->paginate(50,['id','order_id','status','billing_reason','amount_due','amount_paid','amount_remaining','attempt_count','issued_at','paid_at']),'totals'=>['paid_invoice_amount'=>(int)DB::table('membership_invoices')->where('status','paid')->sum('amount_paid'),'open_invoice_remaining'=>(int)DB::table('membership_invoices')->where('status','open')->sum('amount_remaining')],'ready'=>StripeTest::configured()]),$r);
    }
    public function refreshInvoice(Request $r,\App\Services\MembershipBilling $service){
        $this->guard($r);LabelSecurity::password($r);
        $v=$r->validate(['invoice'=>'required|string|max:255|regex:/^in_[A-Za-z0-9_]+$/D']);
        try{$service->refresh($v['invoice']);}
        catch(\Throwable $e){throw ValidationException::withMessages(['invoice'=>'Invoice could not be verified. No financial adjustment applied.']);}
        if(!DB::table('membership_invoices')->where('id',$v['invoice'])->exists())throw ValidationException::withMessages(['invoice'=>'Invoice is not matched to a Polyversal membership.']);
        LabelSecurity::audit($r,'commerce.test_invoice_refreshed',$v['invoice']);
        return back()->with('status','Membership invoice refreshed from Stripe.');
    }
    public function report(Request $r,\App\Services\CentralPayments $service){
        $this->guard($r);
        try{$report=$service->summary();}catch(\Throwable $e){throw ValidationException::withMessages(['operation'=>'Could not verify Stripe test financial data. No cached balance substituted.']);}
        return LabelSecurity::privatePage(Inertia::render('StripeReport',['report'=>$report]),$r);
    }
    public function dispute(Request $r,int $id,\App\Services\CentralPayments $service){
        $this->guard($r);
        try{$data=$service->dispute($id);}catch(\Throwable $e){throw ValidationException::withMessages(['operation'=>'Could not verify dispute with Stripe.']);}
        return LabelSecurity::privatePage(Inertia::render('StripeDispute',['dispute'=>$data,'review'=>$id,'actionState'=>DB::table('stripe_dispute_actions')->where('dispute_id',$data['id'])->first(['action','status'])]),$r);
    }
    public function disputeAction(Request $r,int $id,\App\Services\DisputeManagement $service){
        $this->guard($r);LabelSecurity::password($r);
        $v=$r->validate(['action'=>'required|in:submit,accept','evidence'=>'nullable|string|max:10000','confirmed'=>'required|accepted']);
        try{$service->action($id,$v['action'],$v['evidence']??'',$r->user()->id);}
        catch(ValidationException $e){throw $e;}catch(\Throwable $e){throw ValidationException::withMessages(['dispute'=>'Stripe action outcome unconfirmed. Retain the hold and verify the existing response.']);}
        return back()->with('status','Stripe confirmed the test dispute response. Financial hold remains until final outcome reconciliation.');
    }
    public function settleDispute(Request $r,int $id,\App\Services\DisputeManagement $service){
        $this->guard($r);LabelSecurity::password($r);
        $r->validate(['confirmed'=>'required|accepted']);
        try{$amount=$service->settle($id,$r->user()->id);}
        catch(ValidationException $e){throw $e;}catch(\Throwable $e){throw ValidationException::withMessages(['dispute'=>'Could not verify final dispute settlement. Hold retained.']);}
        return back()->with('status','Test dispute reconciled. '.$amount.' cents debited.');
    }
    public function issueRefund(Request $r,string $id,\App\Services\CentralPayments $service){
        $this->guard($r);LabelSecurity::password($r);
        $v=$r->validate(['amount_cents'=>'required|integer|min:1|max:100000','confirmed'=>'required|accepted']);
        try{$service->requestRefund($id,(int)$v['amount_cents'],$r->user()->id);}
        catch(ValidationException $e){throw $e;}
        catch(\Throwable $e){throw ValidationException::withMessages(['operation'=>'Outcome not confirmed. Inspect the saved operation and retry only that operation.']);}
        return back()->with('status','Stripe returned a refund record. Verify refund history in the review inbox before releasing credits.');
    }
    public function retryRefund(Request $r,string $id,\App\Services\CentralPayments $service){
        $this->guard($r);LabelSecurity::password($r);
        try{$service->execute($id);}catch(ValidationException $e){throw $e;}catch(\Throwable $e){throw ValidationException::withMessages(['operation'=>'Refund outcome not confirmed. Pending operation retained.']);}
        return back()->with('status','Stripe returned a refund record. Reconcile from the inbox.');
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
