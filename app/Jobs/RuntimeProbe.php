<?php
namespace App\Jobs;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

final class RuntimeProbe implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 15;
    public function __construct(public string $token) {}
    public function handle(): void
    {
        Cache::store('redis')->put('runtime-probe:'.$this->token, 'processed', 300);
    }
}
