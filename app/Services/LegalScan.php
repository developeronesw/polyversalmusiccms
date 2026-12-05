<?php
namespace App\Services;
use Symfony\Component\Process\Process;
use Illuminate\Validation\ValidationException;
final class LegalScan
{
    // Test installations may use synthetic documents without a scanner.
    // When required, scanner errors, timeouts and infection all fail closed.
    public static function check(string $path):void{
        if(!config('polyversal.legal_scan_required'))return;
        try{
            if(!is_file($path)||!is_executable('/usr/bin/clamdscan'))throw new \RuntimeException('Scanner unavailable');
            $p=new Process(['/usr/bin/clamdscan','--stream','--no-summary',$path]);
            $p->setTimeout(30);
            if($p->run()!==0)throw new \RuntimeException('Scan rejected');
        }catch(\Throwable $e){throw ValidationException::withMessages(['file'=>'Document scanning did not succeed. Upload rejected; contact the label.']);}
    }
}
