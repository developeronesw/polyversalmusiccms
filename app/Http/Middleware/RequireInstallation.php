<?php
namespace App\Http\Middleware;
use App\Services\InstallationState;
use Closure;
use Illuminate\Http\Request;
class RequireInstallation
{
    public function handle(Request $request, Closure $next)
    {
        return InstallationState::installed() ? $next($request) : redirect()->route('setup.show');
    }
}
