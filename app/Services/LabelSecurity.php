<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
final class LabelSecurity
{
    public static function owner(Request $r):void {abort_unless($r->user()?->role==='owner',403);self::mfa($r);}
    public static function mfa(Request $r):void {
        abort_unless(config('polyversal.label_alpha'),503,'Label alpha is disabled.');
        $u=User::find($r->user()?->id);
        abort_unless($u&&$u->hasVerifiedEmail()&&$u->mfa_secret&&$r->session()->get('mfa_verified')===[$u->id,$u->mfa_version],403,'Verified email and MFA required.');
    }
    public static function password(Request $r):void{
        $v=$r->validate(['password'=>'required|string|max:128']);
        if(!Hash::check($v['password'],User::findOrFail($r->user()->id)->password))throw ValidationException::withMessages(['password'=>'Incorrect password.']);
    }
    public static function audit(Request $r,string $event,int|string $record):void{
        DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>$event,'details'=>json_encode(['record'=>$record],JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }
    public static function privatePage($page,Request $r){
        return $page->toResponse($r)->header('Cache-Control','no-store, private')->header('Referrer-Policy','no-referrer');
    }
}
