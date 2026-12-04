<?php
namespace App\Console\Commands;
use App\Models\Setting;
use App\Models\User;
use App\Services\InstallationState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UpgradeHealth extends Command
{
    protected $signature='polyversal:upgrade-health {version} {database}';
    protected $description='Check offline candidate version, database identity, core records and compiled assets';
    public function handle(): int
    {
        try {
            if (!InstallationState::installed() || !$this->laravel->isDownForMaintenance()) throw new \RuntimeException('Candidate must be offline.');
            $state=InstallationState::read();
            if (config('polyversal.version')!==$this->argument('version') || $state['database']['database']!==$this->argument('database') || DB::selectOne('select current_database() as name')->name!==$this->argument('database')) throw new \RuntimeException('Unexpected version or database.');
            if (User::where('role','owner')->count()!==1 || !Setting::read('site',[]) || !is_file(public_path('build/manifest.json'))) throw new \RuntimeException('Core health check failed.');
            // Decrypt the owner secret when present, proving the original application key survived.
            $owner=User::where('role','owner')->firstOrFail();
            if ($owner->mfa_secret!==null && !preg_match('/^[A-Z2-7]{32}$/D',$owner->mfa_secret)) throw new \RuntimeException('MFA secret cannot be read.');
            $manifest=json_decode(file_get_contents(public_path('build/manifest.json')),true,32,JSON_THROW_ON_ERROR);
            foreach($manifest as $entry) if (!isset($entry['file']) || !is_file(public_path('build/'.$entry['file']))) throw new \RuntimeException('Compiled asset missing.');
            $state['version']=config('polyversal.version');
            InstallationState::write($state);
            $this->info('Offline candidate health verified.');
            return self::SUCCESS;
        } catch (\Throwable $e) { $this->error('Candidate health check failed.'); return self::FAILURE; }
    }
}
