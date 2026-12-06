<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$root=dirname(__DIR__);
foreach (['data','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache'] as $dir) {
    if (!is_dir($root.'/'.$dir) && !mkdir($root.'/'.$dir,0700,true)) throw new RuntimeException('Cannot initialize '.$dir);
}
if (is_file($root.'/data/installation.enc')) { fwrite(STDERR,"Already installed. Refusing setup-key generation.\n"); exit(1); }
if (!file_exists($root.'/.env') && !file_exists($root.'/data/.env')) {
    $template=file_get_contents($root.'/.env.example');
    if ($template===false) throw new RuntimeException('Missing .env.example');
    $env=str_replace("APP_KEY=\n","APP_KEY=base64:".base64_encode(random_bytes(32))."\n",$template);
    $env.="\nREDIS_PREFIX=pv_".bin2hex(random_bytes(16))."_\n";
    if (file_put_contents($root.'/.env',$env,LOCK_EX)===false) throw new RuntimeException('Cannot write environment file');
}
if (file_exists($root.'/data/setup-key.hash')) { fwrite(STDERR,"Setup key already provisioned. Keep the original key or use documented offline recovery.\n"); exit(1); }
$key=bin2hex(random_bytes(32));
if (file_put_contents($root.'/data/setup-key.hash',hash('sha256',$key)."\n",LOCK_EX)===false) throw new RuntimeException('Cannot provision setup key');
echo "One-time installation key (keep private): ".$key.PHP_EOL;
echo "Visit your HTTPS domain to begin setup.\n";
