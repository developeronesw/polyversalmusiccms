<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Auth\Events\Verified;
use Inertia\Inertia;

class EmailVerificationController
{
    public function show(Request $request)
    {
        return Inertia::render('VerifyEmail',['verified'=>$request->user()->hasVerifiedEmail()]);
    }
    public function send(Request $request)
    {
        if (!$request->user()->hasVerifiedEmail()) {
            try { $request->user()->sendEmailVerificationNotification(); }
            catch (\Throwable $e) { return back()->with('status','Verification email could not be sent. Check SMTP settings.'); }
        }
        return back()->with('status','Verification email requested. Check your inbox.');
    }
    public function verify(Request $request,string $id,string $hash)
    {
        $user=$request->user();
        abort_unless(hash_equals((string)$user->getKey(),$id)&&hash_equals(sha1($user->getEmailForVerification()),$hash),403);
        if (!$user->hasVerifiedEmail() && $user->markEmailAsVerified()) event(new Verified($user));
        return redirect('/verify-email')->with('status','Email address verified.');
    }
}
