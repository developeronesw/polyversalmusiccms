<?php
namespace App\Services;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
final class MailSettings
{
    public static function load(): void
    {
        $record=Setting::read('smtp',[]);
        if (!isset($record['encrypted'])) return;
        $data=json_decode(Crypt::decryptString($record['encrypted']),true,32,JSON_THROW_ON_ERROR);
        config(['mail.default'=>'smtp','mail.mailers.smtp'=>$data['mailer'],'mail.from.address'=>$data['from'],'mail.from.name'=>Setting::read('site',[])['name']??'Polyversal Music']);
    }
}
