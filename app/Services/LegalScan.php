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
        $stage='preflight';$exit=null;
        try{
            if(!is_file($path)||!is_readable($path)||!is_executable('/usr/bin/clamdscan'))throw new \RuntimeException('Scanner unavailable');
            $stage='process';
            // Use the known, readable application directory rather than an inherited operator cwd.
            $p=new Process(['/usr/bin/clamdscan','--stream','--no-summary',$path],base_path());
            $p->setTimeout(30);
            $exit=$p->run();
            if($exit!==0)throw new \RuntimeException('Scan rejected');
        }catch(\Throwable $e){
            // Do not record the document name, contents, scanner output, or exception message.
            \Illuminate\Support\Facades\Log::warning('Legal scanner rejected upload',['stage'=>$stage,'exit_code'=>$exit,'exception'=>get_class($e)]);
            throw ValidationException::withMessages(['file'=>'Document scanning did not succeed. Upload rejected; contact the label.']);
        }
    }
}
