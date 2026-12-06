<?php
declare(strict_types=1);
/**
 * Initialize a fresh release from its web entry point.
 * Deployment MUST protect data/ and make it writable by the site PHP account.
 * The operator reads the one-time key through SSH/SFTP/the hosting file manager,
 * never via HTTP. Existing installations are never regenerated.
 */
function polyversal_prepare_first_visit(string $root): bool
{
    $data=$root.'/data';
    if (is_file($root.'/.env')) return true;
    if (!is_dir($data) || is_link($data) || !is_writable($data)) return false;
    $lock=fopen($data.'/bootstrap.lock','c');
    if (!$lock) return false;
    try {
        if (!flock($lock,LOCK_EX)) return false;
        if (is_file($data.'/installation.enc')) return is_file($data.'/.env');
        if (is_file($data.'/.env') && is_file($data.'/setup-key.hash')) return true;
        $old=umask(0077);
        try {
            if (!is_file($data.'/.env')) {
                $template=file_get_contents($root.'/.env.example');
                if ($template===false || !str_contains($template,"APP_KEY=\n")) return false;
                $env=str_replace("APP_KEY=\n","APP_KEY=base64:".base64_encode(random_bytes(32))."\n",$template);
                $env.="\nREDIS_PREFIX=pv_".bin2hex(random_bytes(16))."_\n";
                $tmp=tempnam($data,'.env-');
                if ($tmp===false) return false;
                if (!chmod($tmp,0600) || file_put_contents($tmp,$env,LOCK_EX)===false || !rename($tmp,$data.'/.env')) { @unlink($tmp); return false; }
            }
            if (!is_file($data.'/setup-key.hash')) {
                $key=bin2hex(random_bytes(32));
                if (file_put_contents($data.'/setup-key.txt',$key."\n",LOCK_EX)===false || !chmod($data.'/setup-key.txt',0600)) return false;
                if (file_put_contents($data.'/setup-key.hash',hash('sha256',$key)."\n",LOCK_EX)===false) return false;
            }
            return true;
        } finally { umask($old); }
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}
