<?php
namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Private media primitives. Callers MUST authorize the artist and asset record
 * before calling these methods. No HTTP routes or public object URLs are provided.
 */
final class MediaStorage
{
    private function localDisk(): FilesystemAdapter
    {
        return Storage::build([
                'driver'=>'local','root'=>InstallationState::path('media'),
                'visibility'=>'private','directory_visibility'=>'private','throw'=>true,
                'serve'=>false,
            ]);
    }
    private function driver(): string
    {
        $driver=config('polyversal.media_driver','local');
        if (!in_array($driver,['local','s3'],true)) throw new RuntimeException('Unknown media storage backend.');
        return $driver;
    }
    /** Use SDK directly for ACL-disabled buckets (S3 Object Ownership / bucket owner enforced). */
    private function s3(): \Aws\S3\S3Client
    {
        $config=config('polyversal.media_s3');
        if (!is_array($config)||empty($config['bucket'])||empty($config['region'])) throw new RuntimeException('S3 storage has not been provisioned.');
        $options=['version'=>'latest','region'=>$config['region'],'use_path_style_endpoint'=>(bool)($config['use_path_style_endpoint']??false)];
        if (!empty($config['endpoint'])) $options['endpoint']=$config['endpoint'];
        if (!empty($config['key'])&&!empty($config['secret'])) $options['credentials']=['key'=>$config['key'],'secret'=>$config['secret']];
        elseif (!empty($config['key'])||!empty($config['secret'])) throw new RuntimeException('Incomplete S3 credentials.');
        return new \Aws\S3\S3Client($options);
    }
    private function s3Args(string $key): array
    {
        $prefix=trim((string)config('polyversal.media_s3.root',''),'/');
        if ($prefix!==''&&!preg_match('#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$#D',$prefix)) throw new RuntimeException('Invalid S3 media prefix.');
        return ['Bucket'=>config('polyversal.media_s3.bucket'),'Key'=>($prefix===''?'':$prefix.'/').$key];
    }
    private function key(int $artistId,string $assetId): string
    {
        if ($artistId<1 || !preg_match('/^[a-f0-9]{32}$/D',$assetId)) throw new InvalidArgumentException('Invalid media identity.');
        return 'artists/'.$artistId.'/objects/'.$assetId;
    }
    /** @param resource $stream Readable stream of already validated media. */
    public function store(int $artistId,$stream): string
    {
        if (!is_resource($stream)||get_resource_type($stream)!=='stream') throw new InvalidArgumentException('A readable media stream is required.');
        $id=bin2hex(random_bytes(16));
        $key=$this->key($artistId,$id);
        if ($this->driver()==='s3') {
            // Privacy is enforced by bucket policy, not an object ACL.
            $this->s3()->putObject($this->s3Args($key)+['Body'=>$stream,'ContentType'=>'application/octet-stream']);
        } elseif (!$this->localDisk()->put($key,$stream,['visibility'=>'private'])) throw new RuntimeException('Media could not be stored.');
        return $id;
    }
    /** @return resource */
    public function read(int $artistId,string $assetId)
    {
        $key=$this->key($artistId,$assetId);
        if ($this->driver()==='s3') {
            $result=$this->s3()->getObject($this->s3Args($key)+['@http'=>['stream'=>true]]);
            $stream=$result['Body']->detach();
        } else $stream=$this->localDisk()->readStream($key);
        if (!is_resource($stream)) throw new RuntimeException('Media is unavailable.');
        return $stream;
    }
    /** Internal compensation for an uncommitted object. Never expose directly to HTTP. */
    public function discardUncommitted(int $artistId,string $assetId): void
    {
        $key=$this->key($artistId,$assetId);
        if($this->driver()==='local') {
            if(!$this->localDisk()->delete($key))throw new RuntimeException('Object cleanup failed.');
        }else $this->s3()->deleteObject($this->s3Args($key));
    }
    public function exists(int $artistId,string $assetId): bool
    {
        $key=$this->key($artistId,$assetId);
        if ($this->driver()==='local') return $this->localDisk()->exists($key);
        $args=$this->s3Args($key);
        return $this->s3()->doesObjectExistV2($args['Bucket'],$args['Key']);
    }
}
