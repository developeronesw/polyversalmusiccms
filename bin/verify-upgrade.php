<?php
declare(strict_types=1);
// Standalone verifier: never bootstrap Laravel or execute the candidate as root.
if (PHP_SAPI!=='cli' || $argc!==6) exit(2);
require dirname(__DIR__).'/app/Services/ReleaseStager.php';
use App\Services\ReleaseStager;
try {
    [$script,$archive,$manifest,$signature,$key,$current]=$argv;
    foreach ([$manifest=>65536,$signature=>16384,$key=>65536,$archive=>268435456] as $file=>$max)
        if (!is_file($file)||filesize($file)>$max||filesize($file)<1) throw new RuntimeException('Invalid release input.');
    $raw=file_get_contents($manifest);
    $version=json_decode($raw,true,16,JSON_THROW_ON_ERROR)['version']??'';
    if (!is_string($version)||!preg_match('/^\d+\.\d+\.\d+$/D',$version)||!version_compare($version,$current,'>')) throw new RuntimeException('Not a newer stable version.');
    $m=ReleaseStager::verifyManifest($raw,base64_decode(trim(file_get_contents($signature)),true),file_get_contents($key),$version);
    if (filesize($archive)!==$m['size']||!hash_equals($m['sha256'],hash_file('sha256',$archive))) throw new RuntimeException('Archive integrity check failed.');
    ReleaseStager::inspectArchive($archive,$version);
    echo $version.PHP_EOL;
} catch (Throwable $e) { fwrite(STDERR,"Release verification failed.\n"); exit(1); }
