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
    private function disk(): FilesystemAdapter
    {
        return match(config('polyversal.media_driver','local')) {
            'local'=>Storage::build([
                'driver'=>'local','root'=>InstallationState::path('media'),
                'visibility'=>'private','directory_visibility'=>'private','throw'=>true,
                'serve'=>false,
            ]),
            's3'=>$this->s3(),
            default=>throw new RuntimeException('Unknown media storage backend.'),
        };
    }
    private function s3(): FilesystemAdapter
    {
        $config=config('polyversal.media_s3');
        if (!is_array($config)||empty($config['bucket'])||empty($config['region'])) throw new RuntimeException('S3 storage has not been provisioned.');
        return Storage::build($config);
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
        if (!$this->disk()->put($this->key($artistId,$id),$stream,['visibility'=>'private'])) throw new RuntimeException('Media could not be stored.');
        return $id;
    }
    /** @return resource */
    public function read(int $artistId,string $assetId)
    {
        $stream=$this->disk()->readStream($this->key($artistId,$assetId));
        if (!is_resource($stream)) throw new RuntimeException('Media is unavailable.');
        return $stream;
    }
    public function exists(int $artistId,string $assetId): bool
    {
        return $this->disk()->exists($this->key($artistId,$assetId));
    }
}
