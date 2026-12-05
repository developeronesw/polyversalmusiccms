<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [\App\Http\Middleware\BrowserSecurityHeaders::class,\App\Http\Middleware\HandleInertiaRequests::class]);
        $middleware->validateCsrfTokens(except: ['commerce/webhook']);
        $middleware->trimStrings(except: ['setup_key','db_password','smtp_password','stripe_secret_key','stripe_publishable_key','stripe_webhook_secret']);
        $middleware->alias(['installed'=>\App\Http\Middleware\RequireInstallation::class,'staff'=>\App\Http\Middleware\RequireStaff::class,'administrator'=>\App\Http\Middleware\RequireAdministrator::class,'mfa'=>\App\Http\Middleware\RequireSecondFactor::class,'owner'=>\App\Http\Middleware\RequireOwner::class]);
        $middleware->redirectGuestsTo(fn () => \App\Services\InstallationState::installed() ? '/login' : '/setup');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['setup_key','password','password_confirmation','db_password','smtp_password','code','token','invite_code','signer','document_hash','play_token','stripe_secret_key','stripe_publishable_key','stripe_webhook_secret','smtp_user','evidence']);
    })->create();
if (!is_file(dirname(__DIR__).'/.env') && is_file(dirname(__DIR__).'/data/.env')) {
    $app->useEnvironmentPath(dirname(__DIR__).'/data');
}
return $app;
