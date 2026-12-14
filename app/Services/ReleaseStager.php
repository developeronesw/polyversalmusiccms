<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/** Downloads and verifies a release without extracting or activating it. */
final class ReleaseStager
{
    private const REPO = 'developeronesw/polyversalmusiccms';
    private const MAX_BYTES = 256 * 1024 * 1024;

    public function stage(string $tag, ?string $commit=null): array
    {
        if (!preg_match('/^v?\d+\.\d+\.\d+$/D',$tag)) throw new RuntimeException('Invalid release tag.');
        $version=ltrim($tag,'v');
        if (!version_compare($version,config('polyversal.version'),'>')) throw new RuntimeException('Not a newer release.');
        $keyPath=InstallationState::path('update-public.pem');
        if (!is_file($keyPath)) throw new RuntimeException('No release verification key has been provisioned.');
        $publicKey=file_get_contents($keyPath);
        if (!$publicKey || !openssl_pkey_get_public($publicKey)) throw new RuntimeException('Invalid release verification key.');
        $root='https://github.com/'.self::REPO.'/releases/download/'.rawurlencode($tag).'/';
        $dir=InstallationState::path('updates');
        if ((!is_dir($dir) && !mkdir($dir,0700,true)) || is_link($dir)) throw new RuntimeException('Cannot prepare private staging.');
        $lock=fopen($dir.'/stage.lock','c');
        if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Another update is being staged.');
        $temp=$dir.'/.'.bin2hex(random_bytes(16));
        try {
            // Metadata and signature are bounded before parsing; the ZIP remains on disk.
            $this->download($root.'release-manifest.json',$temp.'.manifest',65536);
            $this->download($root.'release-manifest.sig',$temp.'.sig',16384);
            $manifest=file_get_contents($temp.'.manifest');
            $signature=base64_decode(trim(file_get_contents($temp.'.sig')),true);
            $m=self::verifyManifest($manifest,$signature,$publicKey,$version);
            if ($commit!==null && ($m['commit']??null)!==$commit) throw new RuntimeException('Signed commit mismatch.');
            $this->download($root.$m['file'],$temp.'.zip',$m['size']);
            if (filesize($temp.'.zip')!==$m['size'] || !hash_equals($m['sha256'],hash_file('sha256',$temp.'.zip'))) throw new RuntimeException('Release size or digest does not match.');
            self::inspectArchive($temp.'.zip',$version);
            if ($commit!==null) {
                $zip=new ZipArchive();
                if ($zip->open($temp.'.zip')!==true) throw new RuntimeException('Unreadable build.');
                try {
                    if (trim((string)$zip->getFromName('BUILD_COMMIT',128))!==$commit) throw new RuntimeException('Package commit mismatch.');
                } finally { $zip->close(); }
            }
            $target=$dir.'/verified-'.$version.'-'.$m['sha256'].'.zip';
            if (!rename($temp.'.zip',$target)) throw new RuntimeException('Cannot finalize staging.');
            chmod($target,0600);
            // Retain the exact signed bytes for independent operator verification at activation.
            foreach (['manifest','sig'] as $ext) {
                if (!rename($temp.'.'.$ext,$target.'.'.$ext)) throw new RuntimeException('Cannot preserve signed release metadata.');
                chmod($target.'.'.$ext,0600);
            }
            return ['version'=>$version,'sha256'=>$m['sha256'],'file'=>basename($target),'status'=>'staged'];
        } finally {
            foreach (['.manifest','.sig','.zip'] as $ext) if (is_file($temp.$ext)) @unlink($temp.$ext);
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
    public static function verifyManifest(string $raw,string|false $signature,string $key,string $version): array
    {
        if ($signature===false || openssl_verify($raw,$signature,$key,OPENSSL_ALGO_SHA256)!==1) throw new RuntimeException('Release signature verification failed.');
        $m=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($m) || ($m['repository']??null)!==self::REPO || ($m['version']??null)!==$version
            || ($m['file']??null)!=='PolyversalMusicCMS-'.$version.'.zip'
            || !is_int($m['size']??null) || $m['size']<1 || $m['size']>self::MAX_BYTES
            || !is_string($m['sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$m['sha256'])) throw new RuntimeException('Invalid release manifest.');
        return $m;
    }
    private function download(string $url,string $path,int $limit): void
    {
        $handle=fopen($path,'x+b');
        if (!$handle) throw new RuntimeException('Cannot open stage file.');
        chmod($path,0600);
        try {
            $response=Http::withUserAgent('PolyversalMusicCMS/'.config('polyversal.version'))->connectTimeout(8)->timeout(120)
                ->withOptions(['allow_redirects'=>['protocols'=>['https'],'max'=>3],'sink'=>$handle,
                    'progress'=>function($total,$received)use($limit){
                        if ($total>$limit || $received>$limit) throw new RuntimeException('Release download exceeds size limit.');
                    }])->get($url);
            if (!$response->successful()) throw new RuntimeException('Release asset unavailable.');
        } finally { if (is_resource($handle)) fclose($handle); }
        clearstatcache(true,$path);
        if (!is_file($path) || filesize($path)>$limit) throw new RuntimeException('Invalid downloaded file.');
    }
    public static function inspectArchive(string $path,string $version): void
    {
        $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::CHECKCONS)!==true) throw new RuntimeException('Invalid release archive.');
        try {
            $total=0;$seen=[];
            if ($zip->numFiles>100000) throw new RuntimeException('Archive contains too many entries.');
            for ($i=0;$i<$zip->numFiles;$i++){
                $s=$zip->statIndex($i);$name=$s['name'];
                if (!preg_match('#^[A-Za-z0-9_@.+/-]+$#D',$name) || str_starts_with($name,'/') || preg_match('#(^|/)\.\.?(/|$)#',$name) || str_contains($name,'//')) throw new RuntimeException('Unsafe archive path.');
                if (isset($seen[$name])) throw new RuntimeException('Duplicate archive path.');
                $seen[$name]=true;
                if (preg_match('#(^|/)\.env(?:$|\.)#',$name) && $name!=='.env.example') throw new RuntimeException('Archive contains environment secrets.');
                if (preg_match('#^(data|storage)/#',$name) && !str_ends_with($name,'/') && !str_ends_with($name,'/.gitignore')) throw new RuntimeException('Archive contains persistent data.');
                if ($zip->getExternalAttributesIndex($i,$opsys,$attr) && $opsys===ZipArchive::OPSYS_UNIX && (($attr>>16)&0170000)===0120000) throw new RuntimeException('Archive contains a symbolic link.');
                $total+=(int)$s['size'];
                if ($total>1024*1024*1024) throw new RuntimeException('Archive expansion exceeds limit.');
            }
            foreach (['index.php','vendor/autoload.php','public/build/manifest.json','VERSION'] as $required) if (!isset($seen[$required])) throw new RuntimeException('Release is missing required files.');
            if (trim((string)$zip->getFromName('VERSION',128))!==$version) throw new RuntimeException('Archive version mismatch.');
        } finally { $zip->close(); }
    }
}
