<?php
namespace App\Services;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
final class StripeSettings
{
    public static function read():array{
        $record=Setting::read('stripe_test',[]);
        if(isset($record['encrypted'])){
            // A damaged saved configuration must fail closed rather than use different environment credentials.
            $data=json_decode(Crypt::decryptString($record['encrypted']),true,16,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new \RuntimeException('Invalid stored Stripe configuration.');
            return $data;
        }
        return ['secret_key'=>config('polyversal.stripe_test_key'),'webhook_secret'=>config('polyversal.stripe_webhook_secret'),'publishable_key'=>null,'account_id'=>null];
    }
    public static function save(array $data):void{
        Setting::put('stripe_test',['encrypted'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR))]);
    }
}
