<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
class SessionController
{
    public function show() { return Inertia::render('Login',['site'=>Setting::read('site',[])]); }
    public function store(Request $request)
    {
        $v=$request->validate(['identity'=>'required|string|max:254','password'=>'required|string|max:128','remember'=>'sometimes|boolean']);
        $field=filter_var($v['identity'],FILTER_VALIDATE_EMAIL)?'email':'username';
        if (!Auth::attempt([$field=>strtolower($v['identity']),'password'=>$v['password']],$v['remember']??false)) throw ValidationException::withMessages(['identity'=>'Incorrect credentials.']);
        $request->session()->regenerate();
        $request->session()->forget(['mfa_verified','mfa_enrollment_secret','new_recovery_codes']);
        return redirect(match($request->user()->role){'owner','administrator','moderator','artist'=>'/security',default=>'/'});
    }
    public function destroy(Request $request) { Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken(); return redirect('/login'); }
}
