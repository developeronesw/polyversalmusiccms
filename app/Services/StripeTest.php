<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
use RuntimeException;
final class StripeTest
{
    public static function configured():bool{if(!Commerce::enabled())return false;try{$s=StripeSettings::read();return str_starts_with((string)($s['secret_key']??''),'sk_test_')&&str_starts_with((string)($s['webhook_secret']??''),'whsec_');}catch(\Throwable $e){return false;}}
    public function call(string $method,string $path,array $data=[],?string $key=null):array{
        abort_unless(self::configured(),503,'Test checkout is not configured.');
        if(!preg_match('#^/(checkout/sessions(?:/cs_test_[A-Za-z0-9]+)?|subscriptions/sub_[A-Za-z0-9]+|invoices/in_[A-Za-z0-9_]+|billing_portal/sessions|charges/ch_[A-Za-z0-9_]+|payment_intents/pi_[A-Za-z0-9_]+|refunds|balance|balance_transactions|payouts|disputes/du_[A-Za-z0-9_]+(?:/close)?)$#D',$path))throw new RuntimeException('Invalid Stripe route.');
        if(preg_match('#^/(charges/|payment_intents/|invoices/|balance$|balance_transactions$|payouts$)#',$path)&&$method!=='GET')throw new RuntimeException('Read-only reconciliation route.');
        if($path==='/refunds'&&$method!=='GET'&&($method!=='POST'||!is_string($key)||!preg_match('/^pv-refund-[a-f0-9-]{36}$/D',$key)))throw new RuntimeException('Refund requires persistent idempotency key.');
        if(str_starts_with($path,'/disputes/')&&$method!=='GET'&&($method!=='POST'||!is_string($key)||!preg_match('/^pv-dispute-[a-f0-9-]{36}$/D',$key)))throw new RuntimeException('Dispute action requires durable idempotency key.');
        $http=Http::asForm()->withBasicAuth(StripeSettings::read()['secret_key'],'')->withHeaders(['Stripe-Version'=>'2025-03-31.basil'])->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false]);
        if($key)$http=$http->withHeaders(['Idempotency-Key'=>$key]);
        $response=$method==='GET'?$http->get('https://api.stripe.com/v1'.$path,$data):$http->post('https://api.stripe.com/v1'.$path,$data);
        if(!$response->successful())throw new RuntimeException('Test payment provider request failed.');
        $result=$response->json();if(!is_array($result)||($result['livemode']??false)!==false)throw new RuntimeException('Invalid test provider response.');
        return $result;
    }
    public function event(string $body,string $signature):array{
        abort_unless(self::configured(),503);
        abort_unless(strlen($body)<=1048576,413);
        $time=null;$sigs=[];
        foreach(explode(',',$signature) as $part){[$k,$v]=array_pad(explode('=',$part,2),2,'');if($k==='t'&&ctype_digit($v))$time=(int)$v;if($k==='v1'&&preg_match('/^[a-f0-9]{64}$/D',$v))$sigs[]=$v;}
        abort_unless($time&&abs(time()-$time)<=300,400);
        $expected=hash_hmac('sha256',$time.'.'.$body,StripeSettings::read()['webhook_secret']);
        abort_unless((bool)array_filter($sigs,fn($s)=>hash_equals($expected,$s)),400);
        try{$event=json_decode($body,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $e){abort(400);}
        abort_unless(is_array($event)&&($event['livemode']??null)===false,400);
        return $event;
    }
}
