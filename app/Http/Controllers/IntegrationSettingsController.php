<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Services\{StripeSettings,LabelSecurity,InstallationState,Commerce};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Crypt,Http};
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
final class IntegrationSettingsController
{
    private function owner(Request $r):void{
        $u=$r->user();
        // SMTP configuration must be possible before email verification is available.
        abort_unless($u?->role==='owner'&&$u->mfa_secret&&$r->session()->get('mfa_verified')===[$u->id,$u->mfa_version],403);
    }
    public function payments(Request $r){
        $this->owner($r);
        try{$s=StripeSettings::read();$configured=str_starts_with((string)($s['secret_key']??''),'sk_test_')&&str_starts_with((string)($s['webhook_secret']??''),'whsec_');}catch(\Throwable $e){$s=[];$configured=false;}
        try{$live=StripeSettings::read('live');$liveConfigured=str_starts_with((string)($live['secret_key']??''),'sk_live_')&&str_starts_with((string)($live['webhook_secret']??''),'whsec_');}catch(\Throwable $e){$live=[];$liveConfigured=false;}
        return LabelSecurity::privatePage(Inertia::render('PaymentSettings',['liveConfigured'=>$liveConfigured,'liveAccount'=>$live['account_id']??null,'configured'=>$configured,'account'=>$s['account_id']??null,'publishableConfigured'=>!empty($s['publishable_key']),'enabled'=>Commerce::enabled(),'webhook'=>rtrim(InstallationState::read()['url'],'/').'/commerce/webhook']),$r);
    }
    private function stripeAccount(string $key,bool $live=false):string{
        $http=Http::withBasicAuth($key,'')->withHeaders(['Stripe-Version'=>'2025-03-31.basil'])->acceptJson()->connectTimeout(5)->timeout(12)->withOptions(['allow_redirects'=>false]);
        $balance=$http->get('https://api.stripe.com/v1/balance');
        $account=$http->get('https://api.stripe.com/v1/account');
        $id=$account->json('id');
        if(!$balance->successful()||$balance->json('livemode')!==$live||!$account->successful()||!is_string($id)||!preg_match('/^acct_[A-Za-z0-9]+$/D',$id))throw new \RuntimeException('Stripe test verification failed.');
        return $id;
    }
    public function savePayments(Request $r){
        $this->owner($r);LabelSecurity::password($r);
        $v=$r->validate(['stripe_publishable_key'=>'required|string|max:255|regex:/^pk_test_[A-Za-z0-9_]+$/D','stripe_secret_key'=>'required|string|max:255|regex:/^sk_test_[A-Za-z0-9_]+$/D','stripe_webhook_secret'=>'required|string|max:255|regex:/^whsec_[A-Za-z0-9_]+$/D']);
        try{
            $id=$this->stripeAccount($v['stripe_secret_key']);
            $old=StripeSettings::read();
            // Do not silently switch a ledger to another Stripe account.
            if(DB::table('commerce_orders')->exists()){
                $previous=$old['account_id']??null;
                if(!$previous&&str_starts_with((string)($old['secret_key']??''),'sk_test_'))$previous=$this->stripeAccount($old['secret_key']);
                if($previous!==$id)throw new \RuntimeException('Stripe account mismatch.');
            }
        }catch(\Throwable $e){throw ValidationException::withMessages(['stripe_secret_key'=>'Stripe test verification failed or account does not match existing orders. Existing configuration preserved.']);}
        DB::transaction(function()use($r,$v,$id){
            StripeSettings::save(['publishable_key'=>$v['stripe_publishable_key'],'secret_key'=>$v['stripe_secret_key'],'webhook_secret'=>$v['stripe_webhook_secret'],'account_id'=>$id]);
            LabelSecurity::audit($r,'integration.stripe_test_updated','stripe_test');
        });
        return back()->with('status','Stripe test API connection verified and credentials encrypted. Verify webhook delivery in Stripe separately.');
    }
    public function saveLivePayments(Request $r){
        $this->owner($r);LabelSecurity::password($r);
        $v=$r->validate(['stripe_publishable_key'=>'required|string|max:255|regex:/^pk_live_[A-Za-z0-9_]+$/D','stripe_secret_key'=>'required|string|max:255|regex:/^sk_live_[A-Za-z0-9_]+$/D','stripe_webhook_secret'=>'required|string|max:255|regex:/^whsec_[A-Za-z0-9_]+$/D']);
        try{
            $id=$this->stripeAccount($v['stripe_secret_key'],true);
            $old=StripeSettings::read('live');
            if(!empty($old['account_id'])&&$old['account_id']!==$id)throw new \RuntimeException('Account mismatch.');
        }catch(\Throwable $e){throw ValidationException::withMessages(['stripe_secret_key'=>'Live Stripe account verification failed or account differs from the saved account. Existing credentials preserved.']);}
        DB::transaction(function()use($r,$v,$id){
            StripeSettings::save(['publishable_key'=>$v['stripe_publishable_key'],'secret_key'=>$v['stripe_secret_key'],'webhook_secret'=>$v['stripe_webhook_secret'],'account_id'=>$id],'live');
            LabelSecurity::audit($r,'integration.stripe_live_configured','stripe_live');
        });
        return back()->with('status','Live API credentials verified and encrypted. Live checkout remains disabled until release acceptance; no charge was created.');
    }
    public function email(Request $r){
        $this->owner($r);$stored=Setting::read('smtp',[]);
        return LabelSecurity::privatePage(Inertia::render('EmailSettings',['configured'=>isset($stored['encrypted'])]),$r);
    }
    private function sendTest(Request $r,array $mailer,string $from):void{
        $manager=app('mail.manager');
        config(['mail.mailers.smtp'=>$mailer,'mail.from.address'=>$from,'mail.from.name'=>Setting::read('site',[])['name']??'Polyversal Music']);
        $manager->purge('smtp');
        $manager->mailer('smtp')->raw('Polyversal Music SMTP verification.',fn($m)=>$m->from($from)->to($r->user()->email)->subject('Polyversal SMTP verification'));
    }
    public function saveEmail(Request $r){
        $this->owner($r);LabelSecurity::password($r);
        $v=$r->validate(['smtp_host'=>'required|string|max:253|regex:/^[A-Za-z0-9][A-Za-z0-9.-]*[A-Za-z0-9]$/D','smtp_port'=>'required|integer|in:465,587','smtp_user'=>'required|string|max:255','smtp_password'=>'required|string|max:500','smtp_from'=>'required|email|max:254']);
        $mailer=['transport'=>'smtp','scheme'=>(int)$v['smtp_port']===465?'smtps':'smtp','host'=>$v['smtp_host'],'port'=>(int)$v['smtp_port'],'username'=>$v['smtp_user'],'password'=>$v['smtp_password'],'timeout'=>10,'require_tls'=>true];
        try{$this->sendTest($r,$mailer,$v['smtp_from']);}catch(\Throwable $e){throw ValidationException::withMessages(['smtp_host'=>'SMTP test failed. Existing settings preserved.']);}
        DB::transaction(function()use($r,$mailer,$v){
            Setting::put('smtp',['encrypted'=>Crypt::encryptString(json_encode(['mailer'=>$mailer,'from'=>$v['smtp_from']],JSON_THROW_ON_ERROR))]);
            LabelSecurity::audit($r,'integration.smtp_updated','smtp');
        });
        return back()->with('status','SMTP server accepted the test message. Credentials encrypted and saved.');
    }
    public function testEmail(Request $r){
        $this->owner($r);LabelSecurity::password($r);
        try{
            $record=Setting::read('smtp',[]);
            $data=json_decode(Crypt::decryptString($record['encrypted']??''),true,32,JSON_THROW_ON_ERROR);
            $this->sendTest($r,$data['mailer'],$data['from']);
        }catch(\Throwable $e){throw ValidationException::withMessages(['password'=>'SMTP test failed or settings are not configured.']);}
        LabelSecurity::audit($r,'integration.smtp_tested','smtp');
        return back()->with('status','SMTP server accepted the test message. Check your inbox.');
    }
}
