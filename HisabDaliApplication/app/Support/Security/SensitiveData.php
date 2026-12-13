<?php

namespace App\Support\Security;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * M26.01 Encrypts, decrypts and hashes sensitive values (SRS R1 Part 2b
 * M26.01 §10 "interface SensitiveData"):
 *
 *     SensitiveData::encrypt('+8801711000001');   // "k:3fa2c1d0:eyJpdiI6…" (key id + AES-256-GCM)
 *     SensitiveData::decrypt($cipher);            // tries the key named in the header: current or previous
 *     SensitiveData::lookupHash('mobile', '০১৭১১-০০০০০১');  // HMAC-SHA256 of "+8801711000001"
 *
 * Keys (FR-M26.01-04, kept outside the database and the code):
 *  - config('hisabdali.security.data_key')        DATA_ENC_KEY, 32 random bytes, "base64:..."
 *  - config('hisabdali.security.previous_keys')   DATA_ENC_PREVIOUS_KEYS, comma separated
 *  - config('hisabdali.security.lookup_key')      LOOKUP_HMAC_KEY, different from the data key
 *
 * Stand-in while the keys are not set (local and test only): the data key
 * falls back to APP_KEY and the lookup key to an HMAC of APP_KEY, so the
 * two are still different. Production must set both (FR-M26.01-04).
 *
 * Every ciphertext starts with "k:<key id>:" so mixed rows stay readable
 * during a key rotation (BR-M26.01-05). A value without the header is read
 * with Laravel's own Crypt (values written by the "encrypted" cast).
 */
class SensitiveData
{
    private const PREFIX = 'k:';

    private const CIPHER = 'aes-256-gcm';

    /** @var array<string, Encrypter>|null key id => encrypter, current first */
    private static ?array $encrypters = null;

    public static function encrypt(string $plain): string
    {
        $encrypters = self::encrypters();
        $id = array_key_first($encrypters);

        return self::PREFIX.$id.':'.$encrypters[$id]->encryptString($plain);
    }

    /** @throws DecryptException when no known key opens it (MSG-M26.01-03 is the caller's to show) */
    public static function decrypt(string $cipher): string
    {
        if (! str_starts_with($cipher, self::PREFIX)) {
            return Crypt::decryptString($cipher);
        }

        $parts = explode(':', $cipher, 3);

        if (count($parts) !== 3) {
            throw new DecryptException('The protected value has no key id.');
        }

        [, $id, $payload] = $parts;
        $encrypter = self::encrypters()[$id] ?? null;

        if ($encrypter === null) {
            throw new DecryptException("No key with id {$id} is loaded.");
        }

        return $encrypter->decryptString($payload);
    }

    /** The key id a ciphertext was written with, or null (to find rows left for the rotation job). */
    public static function keyIdOf(string $cipher): ?string
    {
        return str_starts_with($cipher, self::PREFIX) ? (explode(':', $cipher, 3)[1] ?? null) : null;
    }

    /** Id of the current key. */
    public static function currentKeyId(): string
    {
        return (string) array_key_first(self::encrypters());
    }

    /**
     * HMAC-SHA256 of the normalized value (FR-M26.01-02, BR-M26.01-02), for
     * lookups and unique indexes. Null for an empty value.
     */
    public static function lookupHash(string $kind, ?string $plain): ?string
    {
        $normal = SensitiveFields::normalize($kind, $plain);

        if ($normal === null || $normal === '') {
            return null;
        }

        return hash_hmac('sha256', $kind.'|'.$normal, self::lookupKey());
    }

    /** Forget the loaded keys (tests, and after a rotation is deployed). */
    public static function flush(): void
    {
        self::$encrypters = null;
    }

    /** @return array<string, Encrypter> */
    private static function encrypters(): array
    {
        if (self::$encrypters !== null) {
            return self::$encrypters;
        }

        $keys = [];
        $current = (string) (config('hisabdali.security.data_key') ?: config('app.key'));

        if ($current === '') {
            throw new RuntimeException('No data encryption key is set (DATA_ENC_KEY).');
        }

        $previous = config('hisabdali.security.previous_keys', []);
        $previous = is_string($previous) ? array_filter(array_map('trim', explode(',', $previous))) : (array) $previous;

        foreach ([$current, ...$previous] as $key) {
            $raw = self::raw((string) $key);
            $keys[substr(hash('sha256', $raw), 0, 8)] ??= new Encrypter($raw, self::CIPHER);
        }

        return self::$encrypters = $keys;
    }

    private static function lookupKey(): string
    {
        $key = (string) config('hisabdali.security.lookup_key', '');

        if ($key !== '') {
            return self::raw($key);
        }

        // Stand-in: derived from APP_KEY, never equal to the data key.
        return hash_hmac('sha256', 'hisabdali.lookup', self::raw((string) config('app.key')), true);
    }

    /** "base64:..." or a plain 32-byte string → 32 raw bytes. */
    private static function raw(string $key): string
    {
        return str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;
    }
}
