<?php
declare(strict_types=1);
// Disposable CI endpoint only. No cloud credentials or real artist data.
if (getenv('GITHUB_ACTIONS')!=='true') exit(2);
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$root=sys_get_temp_dir().'/pv-s3-roundtrip-'.bin2hex(random_bytes(8));
mkdir($root,0700);
function check(bool $ok,string $label): void { if(!$ok) throw new RuntimeException('Failed: '.$label); }
try {
    $bucket='polyversal-ci-private';
    $options=['version'=>'latest','region'=>'us-east-1','endpoint'=>'http://127.0.0.1:5000','use_path_style_endpoint'=>true,'credentials'=>['key'=>'disposable-ci','secret'=>'disposable-ci']];
    $client=new Aws\S3\S3Client($options);
    $client->createBucket(['Bucket'=>$bucket]);
    $client->putPublicAccessBlock(['Bucket'=>$bucket,'PublicAccessBlockConfiguration'=>['BlockPublicAcls'=>true,'IgnorePublicAcls'=>true,'BlockPublicPolicy'=>true,'RestrictPublicBuckets'=>true]]);
    $client->putBucketOwnershipControls(['Bucket'=>$bucket,'OwnershipControls'=>['Rules'=>[['ObjectOwnership'=>'BucketOwnerEnforced']]]]);
    config(['polyversal.data_path'=>$root,'polyversal.media_driver'=>'s3','polyversal.media_s3'=>['bucket'=>$bucket,'region'=>'us-east-1','endpoint'=>$options['endpoint'],'use_path_style_endpoint'=>true,'key'=>'disposable-ci','secret'=>'disposable-ci','root'=>'private-media']]);
    $storage=new App\Services\MediaStorage();
    $payload=random_bytes(65536);
    $stream=fopen('php://temp','w+b');fwrite($stream,$payload);rewind($stream);
    $id=$storage->store(42,$stream);
    if(is_resource($stream))fclose($stream);
    check($storage->exists(42,$id),'stored object exists');
    check(!$storage->exists(43,$id),'different artist namespace');
    $read=$storage->read(42,$id);
    check(hash_equals(hash('sha256',$payload),hash('sha256',stream_get_contents($read))),'S3 byte round trip');
    fclose($read);
    check($client->headObject(['Bucket'=>$bucket,'Key'=>'private-media/artists/42/objects/'.$id])['ContentLength']===strlen($payload),'expected object key and size');
    $vault=new App\Services\LegalVault();
    $doc=$vault->store(42,'synthetic confidential document');
    check($vault->read(42,$doc)==='synthetic confidential document','local encrypted legal vault');
    check(!$storage->exists(42,$doc),'legal document absent from media bucket');
    check(is_file($root.'/legal-docs/artists/42/'.$doc.'.enc'),'legal document local');
    $list=$client->listObjectsV2(['Bucket'=>$bucket]);
    check((int)$list['KeyCount']===1,'only media object stored remotely');
    echo "PASS: S3-compatible HTTP round trip, ACL-disabled bucket configuration, artist path isolation and local encrypted legal vault.\n";
} finally { Illuminate\Support\Facades\File::deleteDirectory($root); }
