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
            'controlBrand' => fn () => InstallationState::installed() && $request->is('admin','admin/*','artist','artist/*','onboarding','onboarding/*','security','verify-email') ? array_intersect_key(\App\Models\Setting::read('site',[]),array_flip(['name','logo'])) : null,
            'labelAlpha' => fn () => (bool)config('polyversal.label_alpha'),
            'websiteNavigation' => fn () => InstallationState::installed() ? \App\Services\WebsiteContent::navigation() : [],
            'flash' => fn () => $request->session()->get('status'),
            'auth' => fn () => InstallationState::installed() && $request->user() ? array_merge($request->user()->only('id','name','email','role','email_verified_at'),['roles'=>$request->user()->roleNames()]) : null,
        ]);
    }
}
