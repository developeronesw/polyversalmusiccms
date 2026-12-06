<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$root=dirname(__DIR__);
foreach (['data','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache'] as $dir) {
    if (!is_dir($root.'/'.$dir) && !mkdir($root.'/'.$dir,0700,true)) throw new RuntimeException('Cannot initialize '.$dir);
}
if (is_link($root.'/data') || !is_writable($root.'/data')) throw new RuntimeException('Private data directory must be writable by the PHP service account.');
$lock=fopen($root.'/data/bootstrap.lock','c');
if (!$lock) throw new RuntimeException('Cannot open setup lock.');
try {
    if (!flock($lock,LOCK_EX)) throw new RuntimeException('Cannot lock setup.');
    if (is_file($root.'/data/installation.enc')) { fwrite(STDERR,"Already installed. Refusing setup-key generation.\n"); exit(1); }
    if (file_exists($root.'/data/setup-key.hash') || file_exists($root.'/data/setup-key.txt')) { fwrite(STDERR,"Setup key already provisioned. Keep the original key or use documented offline recovery.\n"); exit(1); }
    if (!file_exists($root.'/.env') && !file_exists($root.'/data/.env')) {
        $template=file_get_contents($root.'/.env.example');
        if ($template===false || !str_contains($template,"APP_KEY=\n")) throw new RuntimeException('Missing environment template or application-key placeholder.');
        $env=str_replace("APP_KEY=\n","APP_KEY=base64:".base64_encode(random_bytes(32))."\n",$template);
        $env.="\nREDIS_PREFIX=pv_".bin2hex(random_bytes(16))."_\n";
        $tmp=tempnam($root.'/data','.env-');
        if ($tmp===false) throw new RuntimeException('Cannot create environment file.');
        try {
            if (!chmod($tmp,0600) || file_put_contents($tmp,$env,LOCK_EX)===false || !rename($tmp,$root.'/data/.env')) throw new RuntimeException('Cannot write environment file.');
        } finally { if (is_file($tmp)) unlink($tmp); }
    }
    $key=bin2hex(random_bytes(32));
    if (file_put_contents($root.'/data/setup-key.hash',hash('sha256',$key)."\n",LOCK_EX)===false) throw new RuntimeException('Cannot provision setup key');
    echo "One-time installation key (keep private): ".$key.PHP_EOL;
    echo "Visit your HTTPS domain to begin setup.\n";
} finally { flock($lock,LOCK_UN); fclose($lock); }
