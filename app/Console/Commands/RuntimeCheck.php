<?php
namespace App\Console\Commands;
use App\Jobs\RuntimeProbe;
use App\Services\InstallationState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RuntimeCheck extends Command
{
    protected $signature = 'polyversal:runtime {token : Random 32-character hex probe ID} {--check : Verify that a separate worker processed the probe}';
    protected $description = 'Check installed database, Redis cache and Redis queue worker connectivity';
    public function handle(): int
    {
        $token=(string)$this->argument('token');
        if (!InstallationState::installed() || !preg_match('/^[a-f0-9]{32}$/D',$token)) {
            $this->error('An installed application and a 32-character hexadecimal token are required.'); return self::FAILURE;
        }
        try {
            DB::selectOne('select 1');
            if (config('cache.default')!=='redis' || config('queue.default')!=='redis') throw new \RuntimeException('Redis is not the active cache and queue driver.');
            $cache=Cache::store('redis');
            if ($this->option('check')) {
                if ($cache->get('runtime-probe:'.$token)!=='processed') throw new \RuntimeException('Worker did not process the probe.');
                $cache->forget('runtime-probe:'.$token);
                $this->info('Database, Redis cache and background worker verified.'); return self::SUCCESS;
            }
            $cache->put('runtime-probe:'.$token,'pending',300);
            RuntimeProbe::dispatch($token)->onConnection('redis')->onQueue('diagnostics');
            $this->info('Probe queued. Run a worker for the diagnostics queue and then use --check.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Runtime check failed: verify database, Redis drivers and worker status.'); return self::FAILURE;
        }
    }
}
