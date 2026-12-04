<?php
namespace App\Http\Middleware;
use App\Services\InstallationState;
use Illuminate\Http\Request;
use Inertia\Middleware;
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'flash' => fn () => $request->session()->get('status'),
            'auth' => fn () => InstallationState::installed() ? $request->user()?->only('id','name','email','role') : null,
        ]);
    }
}
