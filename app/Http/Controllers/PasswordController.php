<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
class PasswordController
{
    public function requestForm() { return Inertia::render('PasswordRecovery',['reset'=>false,'token'=>'','email'=>'']); }
    public function send(Request $request) {
        $v=$request->validate(['email'=>'required|email|max:254']);
        try { Password::sendResetLink(['email'=>strtolower($v['email'])]); }
        catch (\Throwable $e) { /* Never disclose account existence or mail errors to guests. */ }
        return back()->with('status','If an eligible account exists and email is configured, a reset link will be sent.');
    }
    public function resetForm(Request $request,string $token) {
        return Inertia::render('PasswordRecovery',['reset'=>true,'token'=>$token,'email'=>(string)$request->query('email','')])->toResponse($request)->header('Cache-Control','no-store, private')->header('Referrer-Policy','no-referrer');
    }
    public function reset(Request $request) {
        $v=$request->validate(['token'=>'required|string|max:256','email'=>'required|email|max:254','password'=>'required|string|min:14|max:72|confirmed']);
        $v['email']=strtolower($v['email']);
        $status=Password::reset($v,function(User $user,string $password) {
            DB::transaction(function()use($user,$password) {
                $user->password=$password;
                $user->setRememberToken(Str::random(60));
                $user->mfa_version=($user->mfa_version??0)+1;
                $user->save();
                DB::table('audit_events')->insert(['user_id'=>$user->id,'event'=>'auth.password_reset','created_at'=>now()]);
            });
            event(new PasswordReset($user));
        });
        if ($status!==Password::PASSWORD_RESET) throw ValidationException::withMessages(['email'=>'Invalid or expired reset request. Request a new link.']);
        return redirect('/login')->with('status','Password reset complete. Your authenticator is still required.');
    }
}
