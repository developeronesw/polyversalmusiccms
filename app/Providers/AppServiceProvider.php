<?php
namespace App\Providers;
use App\Services\InstallationState;
use App\Services\MailSettings;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}
    public function boot(): void
    {
        if (InstallationState::installed()) {
            $config=InstallationState::read();
            config(['database.default'=>'pgsql','database.connections.pgsql'=>array_replace(config('database.connections.pgsql'),$config['database']),'app.url'=>$config['url']]);
            \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(fn ($user,$token) => rtrim($config['url'],'/').'/reset-password/'.rawurlencode($token).'?email='.rawurlencode($user->getEmailForPasswordReset()));
            // Load encrypted mail configuration only when a mail manager is resolved.
            $this->app->resolving('mail.manager',function(){ MailSettings::load(); });
        }
    }
}
