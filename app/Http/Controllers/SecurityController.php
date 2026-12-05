<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Services\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
class SecurityController
{
    private function eligible(User $user):bool{return $user->hasAnyRole(User::PRIVILEGED_ROLES)||(config('polyversal.label_alpha')&&$user->hasVerifiedEmail()&&DB::table('artist_cases')->where('user_id',$user->id)->where('status','claimed')->exists());}
    public function show(Request $request)
    {
        $user=$request->user();
        abort_unless($this->eligible($user),403);
        if ($request->session()->get('mfa_verified')===[$user->id,$user->mfa_version] && $user->mfa_secret)
            return Inertia::render('Security',['enroll'=>false,'verified'=>true,'recovery'=>$request->session()->pull('new_recovery_codes',[])])->toResponse($request)->header('Cache-Control','no-store, private');
        $secret=null;
        if (!$user->mfa_secret) {
            $secret=$request->session()->get('mfa_enrollment_secret');
            if (!is_string($secret)) { $secret=Totp::secret(); $request->session()->put('mfa_enrollment_secret',$secret); }
        }
        return Inertia::render('Security',['enroll'=>!$user->mfa_secret,'verified'=>false,'secret'=>$secret,'recovery'=>[]])->toResponse($request)->header('Cache-Control','no-store, private');
    }
    public function verify(Request $request)
    {
        abort_unless($this->eligible($request->user()),403);
        $v=$request->validate(['code'=>'required|string|max:64','password'=>'nullable|string|max:128']);
        $codes=[];
        $user=DB::transaction(function() use ($request,$v,&$codes) {
            $user=User::query()->lockForUpdate()->findOrFail($request->user()->id);
            if (!$user->mfa_secret) {
                $secret=$request->session()->get('mfa_enrollment_secret');
                if (!is_string($secret)||!Hash::check($v['password']??'',$user->password)) throw ValidationException::withMessages(['code'=>'Enrollment requires your password and authenticator code.']);
                $step=Totp::match($secret,$v['code']);
                if ($step===null) throw ValidationException::withMessages(['code'=>'Invalid or expired code.']);
                $user->mfa_secret=$secret;
                $user->mfa_last_step=$step;
                $user->mfa_version=($user->mfa_version??0)+1;
                for($i=0;$i<8;$i++) $codes[]=bin2hex(random_bytes(12));
                $user->mfa_recovery_hashes=array_map(fn($code)=>hash('sha256',$code),$codes);
            } else {
                $step=Totp::match($user->mfa_secret,$v['code'],$user->mfa_last_step);
                if ($step!==null) $user->mfa_last_step=$step;
                else {
                    $hash=hash('sha256',strtolower(trim($v['code'])));
                    $hashes=$user->mfa_recovery_hashes??[];
                    $index=null; foreach($hashes as $k=>$h) if(hash_equals($h,$hash)) {$index=$k;break;}
                    if ($index===null) throw ValidationException::withMessages(['code'=>'Invalid, expired or already used code.']);
                    unset($hashes[$index]); $user->mfa_recovery_hashes=array_values($hashes);
                }
            }
            $user->save();
            DB::table('audit_events')->insert(['user_id'=>$user->id,'event'=>'auth.mfa_verified','created_at'=>now()]);
            return $user;
        });
        \Illuminate\Support\Facades\Auth::setUser($user);
        $request->session()->regenerate();
        $request->session()->forget('mfa_enrollment_secret');
        $request->session()->put('mfa_verified',[$user->id,$user->mfa_version]);
        if ($codes) { $request->session()->flash('new_recovery_codes',$codes); return redirect('/security'); }
        return redirect($user->hasAnyRole(['owner','administrator','moderator'])?'/admin':($user->hasAnyRole(['artist','producer'])?'/artist':'/onboarding'));
    }
}
