<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
class FirstVisitTest extends TestCase
{
    public function test_first_visit_provisions_once_without_disclosing_key(): void
    {
        require_once base_path('bin/first-visit.php');
        $root=sys_get_temp_dir().'/polyversal-first-'.bin2hex(random_bytes(10));
        mkdir($root.'/data',0700,true);
        copy(base_path('.env.example'),$root.'/.env.example');
        try {
            $this->assertTrue(polyversal_prepare_first_visit($root));
            $this->assertFileExists($root.'/data/.env');
            $secret=trim(file_get_contents($root.'/data/setup-key.txt'));
            $this->assertSame(64,strlen($secret));
            $this->assertSame(hash('sha256',$secret),trim(file_get_contents($root.'/data/setup-key.hash')));
            $env=file_get_contents($root.'/data/.env');
            $this->assertTrue(polyversal_prepare_first_visit($root));
            $this->assertSame($env,file_get_contents($root.'/data/.env'));
            $this->assertSame($secret,trim(file_get_contents($root.'/data/setup-key.txt')));
            file_put_contents($root.'/data/installation.enc','existing installation');
            unlink($root.'/data/.env');
            $this->assertFalse(polyversal_prepare_first_visit($root));
            $this->assertFileDoesNotExist($root.'/data/.env');
        } finally { File::deleteDirectory($root); }
    }
}
