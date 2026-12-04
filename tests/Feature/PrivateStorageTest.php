<?php
namespace Tests\Feature;
use App\Services\MediaStorage;
use App\Services\LegalVault;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PrivateStorageTest extends TestCase
{
    public function test_local_media_and_encrypted_legal_vault_are_separate(): void
    {
        $root=sys_get_temp_dir().'/pv-storage-'.bin2hex(random_bytes(12));
        mkdir($root,0700,true);
        config(['polyversal.data_path'=>$root,'polyversal.media_driver'=>'local']);
        try {
            $media=new MediaStorage();
            $stream=fopen('php://temp','w+b');
            fwrite($stream,'synthetic audio bytes'); rewind($stream);
            $id=$media->store(1,$stream); if(is_resource($stream)) fclose($stream);
            $this->assertTrue($media->exists(1,$id));
            $this->assertFalse($media->exists(2,$id));
            $result=$media->read(1,$id);
            $this->assertSame('synthetic audio bytes',stream_get_contents($result));fclose($result);
            $vault=new LegalVault();
            $doc=$vault->store(1,'synthetic confidential contract');
            $path=$root.'/legal-docs/artists/1/'.$doc.'.enc';
            $this->assertFileExists($path);
            $this->assertStringNotContainsString('synthetic confidential contract',file_get_contents($path));
            $this->assertSame('synthetic confidential contract',$vault->read(1,$doc));
            $this->assertFalse($media->exists(1,$doc));
            mkdir($root.'/legal-docs/artists/2',0700,true);
            copy($path,$root.'/legal-docs/artists/2/'.$doc.'.enc');
            try { $vault->read(2,$doc); $this->fail('Cross-artist ciphertext accepted.'); }
            catch(\RuntimeException $e) { $this->assertSame('Document identity does not match.',$e->getMessage()); }
            $this->expectException(\InvalidArgumentException::class);
            $media->exists(1,'../../secret');
        } finally { File::deleteDirectory($root); }
    }
    public function test_s3_configuration_fails_closed_and_does_not_affect_legal_vault(): void
    {
        $root=sys_get_temp_dir().'/pv-s3-'.bin2hex(random_bytes(12));mkdir($root,0700,true);
        config(['polyversal.data_path'=>$root,'polyversal.media_driver'=>'s3','polyversal.media_s3.bucket'=>null]);
        try {
            $vault=new LegalVault();
            $id=$vault->store(4,'legal fixture');
            $this->assertSame('legal fixture',$vault->read(4,$id));
            $this->expectException(\RuntimeException::class);
            (new MediaStorage())->exists(4,str_repeat('a',32));
        } finally { File::deleteDirectory($root); }
    }
}
