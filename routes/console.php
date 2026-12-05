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
