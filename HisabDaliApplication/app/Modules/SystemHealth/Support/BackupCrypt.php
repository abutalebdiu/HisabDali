<?php

namespace App\Modules\SystemHealth\Support;

use Generator;

/**
 * M26.02 The lock on a backup file (FR-M26.02-03): libsodium's secretstream
 * (XChaCha20-Poly1305), a megabyte at a time, so a large file is never whole
 * in the memory. Added by hand (batch 49).
 *
 * The key is HISAB_BACKUP_KEY ("base64:" and 32 random bytes), a key of its
 * own: never APP_KEY or DATA_ENC_KEY. Older keys, for older files, stand in
 * HISAB_BACKUP_OLD_KEYS with commas between. A file begins with
 * "HISABBK1", the first 8 letters of the key's SHA-256 (so a wrong key is
 * told apart from a broken file) and the header of the stream; the last
 * piece is marked, so a file that was cut short is noticed.
 */
final class BackupCrypt
{
    private const MAGIC = 'HISABBK1';

    private const PIECE = 1048576;

    /** The key new files are locked with; null when none is set. A key that is wrong stops the backup: nobody should think it is locked. */
    public static function key(): ?string
    {
        $text = trim((string) HealthSettings::get('backup.key'));

        return $text === '' ? null : self::raw($text);
    }

    /** ok, none or bad: for the pages. */
    public static function state(): string
    {
        try {
            return self::key() === null ? 'none' : 'ok';
        } catch (BackupException) {
            return 'bad';
        }
    }

    public static function lock(string $from, string $to, string $key): void
    {
        $in = self::open($from, 'rb');
        $out = self::open($to, 'wb');

        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            self::write($out, self::MAGIC.self::id($key).$header);
            $piece = (string) stream_get_contents($in, self::PIECE);

            do {
                $next = (string) stream_get_contents($in, self::PIECE);
                $tag = $next === '' ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
                self::write($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $piece, '', $tag));
                $piece = $next;
            } while ($piece !== '');
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** What is in the file, piece by piece, opened when it is locked. @return Generator<int, string> */
    public static function read(string $path): Generator
    {
        $in = self::open($path, 'rb');

        try {
            $start = (string) stream_get_contents($in, strlen(self::MAGIC));

            if ($start !== self::MAGIC) {
                // A file that calls itself locked and does not begin like one is broken, not open.
                if (str_ends_with($path, '.enc')) {
                    throw new BackupException('broken');
                }

                yield $start;
                while (($piece = (string) stream_get_contents($in, self::PIECE)) !== '') {
                    yield $piece;
                }

                return;
            }

            $key = self::keyWith((string) stream_get_contents($in, 8));
            $header = (string) stream_get_contents($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

            if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw new BackupException('broken');
            }

            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            $last = false;

            while (($piece = (string) stream_get_contents($in, self::PIECE + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)) !== '') {
                $open = $last ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $piece);
                if ($open === false) {
                    throw new BackupException('broken');
                }
                $last = $open[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
                yield $open[0];
            }

            if (! $last) {
                throw new BackupException('broken');
            }
        } finally {
            fclose($in);
        }
    }

    /** The opened file on the disk, for a restore by hand (hisab:backup-open). */
    public static function unlock(string $from, string $to): void
    {
        // Readable for nobody else from its first byte.
        $mask = umask(0077);

        try {
            $out = self::open($to, 'xb');
        } finally {
            umask($mask);
        }

        try {
            foreach (self::read($from) as $piece) {
                self::write($out, $piece);
            }
        } catch (\Throwable $e) {
            @unlink($to);

            throw $e;
        } finally {
            fclose($out);
        }
    }

    /** SHA-256 of what is inside. */
    public static function hashInside(string $path): string
    {
        $hash = hash_init('sha256');
        foreach (self::read($path) as $piece) {
            hash_update($hash, $piece);
        }

        return hash_final($hash);
    }

    private static function raw(string $text): string
    {
        $raw = base64_decode(str_starts_with($text, 'base64:') ? substr($text, 7) : $text, true);

        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new BackupException('bad_key');
        }

        foreach ([config('app.key'), config('hisabdali.security.data_key'), config('hisabdali.security.lookup_key')] as $other) {
            if (is_string($other) && $other !== '' && base64_decode(str_starts_with($other, 'base64:') ? substr($other, 7) : $other, true) === $raw) {
                throw new BackupException('same_key');
            }
        }

        return $raw;
    }

    private static function keyWith(string $id): string
    {
        $old = HealthSettings::get('backup.old_keys');
        $keys = [(string) HealthSettings::get('backup.key'), ...(is_string($old) ? explode(',', $old) : (array) $old)];
        $keys = array_values(array_filter(array_map(fn ($k) => trim((string) $k), $keys), fn ($k) => $k !== ''));

        if ($keys === []) {
            throw new BackupException('no_key');
        }

        foreach ($keys as $text) {
            $raw = self::raw($text);
            if (self::id($raw) === $id) {
                return $raw;
            }
        }

        throw new BackupException('wrong_key');
    }

    private static function id(string $raw): string
    {
        return substr(hash('sha256', $raw), 0, 8);
    }

    /** @return resource */
    private static function open(string $path, string $mode)
    {
        $handle = @fopen($path, $mode);

        return $handle === false ? throw new BackupException(match ($mode) { 'rb' => 'file_gone', 'xb' => 'exists', default => 'folder' }) : $handle;
    }

    /** @param resource $out */
    private static function write($out, string $bytes): void
    {
        if (@fwrite($out, $bytes) !== strlen($bytes)) {
            throw new BackupException('no_space');
        }
    }
}
