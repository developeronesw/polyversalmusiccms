<?php
namespace App\Providers;
use App\Services\InstallationState;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}
    public function boot(): void
    {
        if (InstallationState::installed()) {
            $config = InstallationState::read();
            config(['database.default' => 'pgsql', 'database.connections.pgsql' => array_replace(config('database.connections.pgsql'), $config['database']), 'app.url' => $config['url']]);
        }
    }
}
