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
}
