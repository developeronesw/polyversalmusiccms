<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class RequireStaff
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(in_array($request->user()?->role, ['owner','administrator','moderator'], true), 403);
        return $next($request);
    }
}
