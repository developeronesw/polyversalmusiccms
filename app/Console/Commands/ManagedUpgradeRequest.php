<?php
namespace App\Console\Commands;

use App\Services\UpgradeRequests;
use App\Services\InstallationState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;

class ManagedUpgradeRequest extends Command
{
    protected $signature='polyversal:managed-upgrade {action : claim, finish, status or drained} {first?} {second?}';
    protected $description='Narrow CLI handoff for an independently provisioned deployment service';
    public function handle(): int
    {
        try {
            if (!InstallationState::installed()) return self::FAILURE;
            switch($this->argument('action')){
                case 'claim':
                    $record=UpgradeRequests::claim((string)$this->argument('first'),(string)$this->argument('second'));
                    $this->line($record?json_encode(['id'=>$record['id']],JSON_THROW_ON_ERROR):'null');return self::SUCCESS;
                case 'finish':
                    UpgradeRequests::finish((string)$this->argument('first'),(string)$this->argument('second'));return self::SUCCESS;
                case 'status':
                    $this->line(json_encode(['version'=>config('polyversal.version'),'database'=>InstallationState::read()['database']['database']],JSON_THROW_ON_ERROR));return self::SUCCESS;
                case 'drained':
                    foreach(['default','diagnostics'] as $queue) if (Queue::connection('redis')->size($queue)!==0) throw new \RuntimeException('Pending or reserved jobs.');
                    return self::SUCCESS;
            }
        } catch (\Throwable $e) { $this->error('Managed upgrade request operation failed.'); return self::FAILURE; }
        return self::FAILURE;
    }
}
