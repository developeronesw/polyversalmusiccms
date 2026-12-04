<?php
namespace Tests\Feature;
use App\Services\ReleaseStager;
use Tests\TestCase;
class ReleaseStagerTest extends TestCase
{
    public function test_manifest_signature_and_repository_are_required(): void
    {
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        $public=openssl_pkey_get_details($key)['key'];
        $m=['repository'=>'developeronesw/polyversalmusiccms','version'=>'1.0.0','file'=>'PolyversalMusicCMS-1.0.0.zip','size'=>100,'sha256'=>str_repeat('a',64)];
        $raw=json_encode($m);
        openssl_sign($raw,$sig,$key,OPENSSL_ALGO_SHA256);
        $this->assertSame($m,ReleaseStager::verifyManifest($raw,$sig,$public,'1.0.0'));
        $this->expectException(\RuntimeException::class);
        ReleaseStager::verifyManifest(str_replace('100','101',$raw),$sig,$public,'1.0.0');
    }
    public function test_archive_structure_and_private_data_rejection(): void
    {
        $dir=sys_get_temp_dir().'/pv-archive-'.bin2hex(random_bytes(12));
        mkdir($dir,0700,true);
        $cases=[
            'valid'=>[],
            'traversal'=>['../escaped.php'=>'bad'],
            'private'=>['data/installation.enc'=>'bad'],
            'secret'=>['.env'=>'bad'],
            'storage'=>['storage/app/private/artist-id.pdf'=>'bad'],
            'wrong-version'=>['VERSION'=>'2.0.0'],
        ];
        try {
            foreach($cases as $name=>$extra) {
                $path=$dir.'/'.$name.'.zip';
                $zip=new \ZipArchive();
                $this->assertTrue($zip->open($path,\ZipArchive::CREATE|\ZipArchive::OVERWRITE));
                $files=array_replace(['index.php'=>'<?php','vendor/autoload.php'=>'<?php','public/build/manifest.json'=>'{}','VERSION'=>'1.0.0'], $extra);
                foreach($files as $entry=>$body) $zip->addFromString($entry,$body);
                $zip->close();
                try {
                    ReleaseStager::inspectArchive($path,'1.0.0');
                    $this->assertSame('valid',$name,'Unsafe archive accepted.');
                } catch (\RuntimeException $e) {
                    $this->assertNotSame('valid',$name,'Valid archive rejected.');
                }
            }
            $path=$dir.'/symlink.zip';
            $zip=new \ZipArchive();$zip->open($path,\ZipArchive::CREATE|\ZipArchive::OVERWRITE);
            foreach(['index.php'=>'<?php','vendor/autoload.php'=>'<?php','public/build/manifest.json'=>'{}','VERSION'=>'1.0.0','malicious-link'=>'../private'] as $entry=>$body) $zip->addFromString($entry,$body);
            $zip->setExternalAttributesName('malicious-link',\ZipArchive::OPSYS_UNIX,0120777<<16);
            $zip->close();
            $this->expectException(\RuntimeException::class);
            ReleaseStager::inspectArchive($path,'1.0.0');
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
    }
}
