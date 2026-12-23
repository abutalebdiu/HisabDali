<?php

namespace App\Modules\CropPhotos\Support;

use App\Modules\AiDrafts\Support\DraftPhotos;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M27.01, M27.04 Pictures of plants on the private disk: drawn again as an
 * upright, smaller JPEG, so where, when and with what they were taken is
 * gone; a file that is no picture is refused. Used by CropPhotos and
 * FarmCases. Added by hand (batch 25).
 */
final class PlantPictures
{
    public static function ready(): bool
    {
        return DraftPhotos::ready();
    }

    /** @param list<UploadedFile> $files @return list<array{bytes: string, width: int, height: int}>|null null when one of them cannot be drawn */
    public static function draw(array $files, int $most): ?array
    {
        $drawn = [];

        foreach (array_slice(array_values($files), 0, $most) as $file) {
            $path = (string) $file->getRealPath();
            $one = DraftPhotos::redraw((string) @file_get_contents($path), DraftPhotos::turn($path), (int) CaseSettings::get('photo_side'), (int) CaseSettings::get('photo_quality'));

            if ($one === null) {
                return null;
            }

            $drawn[] = $one;
        }

        return $drawn;
    }

    /** Before the transaction, so that a failed one can take them away again. @param list<array{bytes: string}> $drawn @return list<string>|null paths */
    public static function put(array $drawn, string $folder): ?array
    {
        $paths = [];

        foreach ($drawn as $one) {
            $path = $folder.'/'.now()->format('Y/m').'/'.Str::uuid7().'.jpg';

            if (! self::disk()->put($path, $one['bytes'])) {
                self::remove($paths);

                return null;
            }

            $paths[] = $path;
        }

        return $paths;
    }

    public static function bytes(string $path): ?string
    {
        return self::disk()->exists($path) ? self::disk()->get($path) : null;
    }

    /** @param list<string> $paths */
    public static function remove(array $paths): void
    {
        $paths === [] || self::disk()->delete($paths);
    }

    /** The picture itself, for one who was let in by the controller. */
    public static function show(?string $path): Response
    {
        abort_if($path === null || ! self::disk()->exists($path), 404);

        return self::disk()->response($path, 'photo.jpg', ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
