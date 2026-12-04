<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class RequireStaff
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->hasAnyRole(['owner','administrator','moderator']), 403);
        return $next($request);
    }
}
