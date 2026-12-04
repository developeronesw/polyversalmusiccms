<?php
namespace App\Console\Commands;
use App\Services\InstallationState;
use Illuminate\Console\Command;
class UpgradeOrigin extends Command
{
    protected $signature='polyversal:upgrade-origin';
    protected $description='Print only the offline installation origin for upgrade orchestration';
    public function handle(): int
    {
        if (!InstallationState::installed() || !$this->laravel->isDownForMaintenance()) return self::FAILURE;
        $this->line(InstallationState::read()['url']);
        return self::SUCCESS;
    }
}
