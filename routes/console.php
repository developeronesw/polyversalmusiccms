<?php
use Illuminate\Support\Facades\Artisan;
Artisan::command('polyversal:production-check',function(){
    $failed=0;
    foreach(\App\Services\ProductionReadiness::checks() as $name=>$ok){
        $this->line(($ok?'PASS: ':'BLOCKED: ').$name);
        if(!$ok)$failed++;
    }
    $this->line($failed.' automated readiness blockers. External signed-release, TLS, provider, security and load acceptance are separate required checks.');
    return $failed?1:0;
})->purpose('Readiness diagnostics; does not deploy or enable payments');

Artisan::command('polyversal:financial-check',function(){
    try{$checks=\App\Services\FinancialIntegrity::checks();}catch(\Throwable $e){$this->error('Ledger integrity could not be verified.');return 1;}
    $failed=0;
    foreach($checks as $name=>$count){$this->line(($count?'BLOCKED: ':'PASS: ').$name.' = '.$count);if($count)$failed++;}
    $this->line('Local test-ledger diagnostics only; not provider or bank reconciliation.');
    return $failed?1:0;
})->purpose('Read-only local financial integrity and unresolved operation checks');
