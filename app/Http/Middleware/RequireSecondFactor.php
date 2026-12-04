<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class RequireSecondFactor
{
    public function handle(Request $request,Closure $next)
    {
        $user=$request->user();
        if ($user && in_array($user->role,['owner','administrator','moderator','artist'],true) &&
            (!$user->mfa_secret || $request->session()->get('mfa_verified')!==[$user->id,$user->mfa_version])) return redirect('/security');
        return $next($request);
    }
}
