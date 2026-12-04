<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Inertia\Inertia;

final class ListenerController
{
    public function create(Request $r) {
        return Inertia::render('Register',['site'=>Setting::read('site',[])]);
    }
    public function store(Request $r) {
        $r->merge(['username'=>strtolower((string)$r->input('username','')),'email'=>strtolower((string)$r->input('email',''))]);
        $v=$r->validate(['name'=>'required|string|max:120','username'=>['required','string','min:3','max:40','regex:/^[a-z0-9][a-z0-9_.-]+$/D',Rule::unique('users','username')],'email'=>['required','email','max:254',Rule::unique('users','email')],'password'=>'required|string|min:14|max:72|confirmed']);
        if(strlen($v['password'])>72)throw ValidationException::withMessages(['password'=>'Password must be at most 72 bytes.']);
        try{
            $user=DB::transaction(function()use($v){
                $user=new User($v);$user->role='listener';$user->save();
                return $user;
            });
        }catch(UniqueConstraintViolationException $e){throw ValidationException::withMessages(['email'=>'An account already uses these credentials.']);}
        Auth::login($user);$r->session()->regenerate();
        $r->session()->forget(['mfa_verified','mfa_enrollment_secret','new_recovery_codes']);
        try{$user->sendEmailVerificationNotification();}catch(\Throwable $e){return redirect('/account')->with('status','Account created. Email delivery is unavailable; you can request verification again.');}
        return redirect('/account')->with('status','Account created. Check your inbox to verify your email.');
    }
    public function account(Request $r) {
        return Inertia::render('ListenerAccount',['site'=>Setting::read('site',[]),'profile'=>$r->user()->only('name','username','email','email_verified_at')]);
    }
    public function update(Request $r) {
        $v=$r->validate(['name'=>'required|string|max:120']);
        $r->user()->update(['name'=>$v['name']]);
        return back()->with('status','Profile updated.');
    }
}
