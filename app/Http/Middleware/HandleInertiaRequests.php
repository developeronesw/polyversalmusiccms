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
            'labelAlpha' => fn () => (bool)config('polyversal.label_alpha'),
            'websiteNavigation' => fn () => InstallationState::installed() ? \App\Services\WebsiteContent::navigation() : [],
            'flash' => fn () => $request->session()->get('status'),
            'auth' => fn () => InstallationState::installed() && $request->user() ? array_merge($request->user()->only('id','name','email','role','email_verified_at'),['roles'=>$request->user()->roleNames()]) : null,
        ]);
    }
}
