<?php
namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Encrypted legal document primitives. Restricted to small documents (10 MiB).
 * The signing module must authorize callers and record ownership/audit events.
 * Original identification, tax documents and contracts never enter MediaStorage.
 */
final class LegalVault
{
    private const MAX_BYTES=10485760;
    private function disk(): FilesystemAdapter
    {
        // Always local and private, regardless of the selected media backend.
        return Storage::build([
            'driver'=>'local','root'=>InstallationState::path('legal-docs'),
            'visibility'=>'private','directory_visibility'=>'private','throw'=>true,'serve'=>false,
        ]);
    }
    private function key(int $artistId,string $documentId): string
    {
        if ($artistId<1||!preg_match('/^[a-f0-9]{32}$/D',$documentId)) throw new InvalidArgumentException('Invalid legal document identity.');
        return 'artists/'.$artistId.'/'.$documentId.'.enc';
    }
    public function store(int $artistId,string $bytes): string
    {
        if ($bytes===''||strlen($bytes)>self::MAX_BYTES) throw new InvalidArgumentException('Invalid legal document size.');
        $id=bin2hex(random_bytes(16));
        $key=$this->key($artistId,$id);
        // Bind authenticated ciphertext to both artist and document identity.
        $payload=Crypt::encryptString(json_encode(['artist'=>$artistId,'id'=>$id,'bytes'=>base64_encode($bytes)],JSON_THROW_ON_ERROR));
        if (!$this->disk()->put($key,$payload,['visibility'=>'private'])) throw new RuntimeException('Document could not be stored.');
        return $id;
    }
    /** Internal compensation only, after the caller verifies there is no committed document record. */
    public function discardUncommitted(int $artistId,string $documentId): void
    {
        if(\Illuminate\Support\Facades\DB::table('legal_documents')->where('vault_id',$documentId)->exists())throw new RuntimeException('Committed document cannot be discarded.');
        $this->disk()->delete($this->key($artistId,$documentId));
    }
    public function read(int $artistId,string $documentId): string
    {
        $raw=$this->disk()->get($this->key($artistId,$documentId));
        if (!is_string($raw)||strlen($raw)>32*self::MAX_BYTES/10) throw new RuntimeException('Invalid encrypted document.');
        $payload=json_decode(Crypt::decryptString($raw),true,8,JSON_THROW_ON_ERROR);
        if (($payload['artist']??null)!==$artistId||($payload['id']??null)!==$documentId||!is_string($payload['bytes']??null)) throw new RuntimeException('Document identity does not match.');
        $bytes=base64_decode($payload['bytes'],true);
        if ($bytes===false||strlen($bytes)>self::MAX_BYTES) throw new RuntimeException('Invalid document payload.');
        return $bytes;
    }
}
