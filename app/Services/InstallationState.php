<?php
namespace App\Services;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
final class InstallationState
{
    public static function path(string $file): string { return rtrim(config('polyversal.data_path'), '/').'/'.$file; }
    public static function installed(): bool { return is_file(self::path('installation.enc')); }
    public static function read(): array
    {
        $raw = file_get_contents(self::path('installation.enc'));
        if ($raw === false) throw new RuntimeException('Installation state unavailable.');
        return json_decode(Crypt::decryptString($raw), true, 32, JSON_THROW_ON_ERROR);
    }
    public static function write(array $state): void
    {
        $target = self::path('installation.enc');
        $temporary = tempnam(dirname($target), '.install-');
        if ($temporary === false) throw new RuntimeException('Cannot create installation state.');
        try {
            if (!chmod($temporary, 0600) || file_put_contents($temporary, Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR)), LOCK_EX) === false || !rename($temporary, $target)) {
                throw new RuntimeException('Cannot save installation state.');
            }
        } finally { if (is_file($temporary)) unlink($temporary); }
    }
    public static function verifyKey(string $key): bool
    {
        $path = self::path('setup-key.hash');
        if (!is_file($path)) return false;
        $hash = file_get_contents($path);
        return is_string($hash) && hash_equals(trim($hash), hash('sha256', $key));
    }
}
