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
        // Keep the installer usable before Redis is configured, and isolate Redis keys per installation.
        if (!InstallationState::installed()) {
            if (config('cache.default')==='redis') config(['cache.default'=>'file']);
            if (config('queue.default')==='redis') config(['queue.default'=>'sync']);
        } elseif (config('app.key')) {
            config(['database.redis.options.prefix'=>env('REDIS_PREFIX','pv_'.substr(hash('sha256',config('app.key')),0,24).'_')]);
        }
        if (InstallationState::installed()) {
            $config=InstallationState::read();
            config(['database.default'=>'pgsql','database.connections.pgsql'=>array_replace(config('database.connections.pgsql'),$config['database']),'app.url'=>$config['url']]);
            \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(fn ($user,$token) => rtrim($config['url'],'/').'/reset-password/'.rawurlencode($token).'?email='.rawurlencode($user->getEmailForPasswordReset()));
            \Illuminate\Auth\Notifications\VerifyEmail::createUrlUsing(fn($user)=>rtrim($config['url'],'/').\Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify',now()->addMinutes(60),['id'=>$user->getKey(),'hash'=>sha1($user->getEmailForVerification())],absolute:false));
            // Load encrypted mail configuration only when a mail manager is resolved.
            $this->app->resolving('mail.manager',function(){ MailSettings::load(); });
        }
    }
}
