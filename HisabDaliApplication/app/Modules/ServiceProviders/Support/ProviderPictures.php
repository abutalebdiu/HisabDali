<?php

namespace App\Modules\ServiceProviders\Support;

use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Support\Security\SensitiveData;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * M81.10 The pictures of ProviderPaper, kept as those of an identity check:
 * turned upright and drawn again as a smaller JPEG (place and camera are
 * gone), encrypted before it touches the private disk, no public address.
 * Who may open one is asked by the controllers. Added by hand (batch 23).
 */
final class ProviderPictures
{
    /** What goes on the disk, not written yet. @throws ServiceProviderException picture, picture_small */
    public static function prepare(UploadedFile $file): string
    {
        $picture = AdPicture::read((string) file_get_contents($file->getRealPath())) ?? throw new ServiceProviderException('picture', [], 'picture');

        if (max($picture->width(), $picture->height()) < (int) ProviderRules::get('photo_least')) {
            throw new ServiceProviderException('picture_small', [], 'picture');
        }

        return SensitiveData::encrypt($picture->jpeg((int) ProviderRules::get('photo_side'), mark: false)['bytes']);
    }

    /** @throws ServiceProviderException picture */
    public static function put(string $providerId, string $bytes): string
    {
        $path = 'platform/service_providers/'.$providerId.'/'.Str::uuid7().'.enc';

        return self::disk()->put($path, $bytes) ? $path : throw new ServiceProviderException('picture', [], 'picture');
    }

    /** $minutes: a photo buyers see may stay in their browser for a moment; a paper never. */
    public static function show(?ProviderPaper $paper, int $minutes = 0): Response
    {
        abort_if($paper === null || $paper->file_path === null || ! self::disk()->exists($paper->file_path), 404);

        return response(SensitiveData::decrypt((string) self::disk()->get($paper->file_path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="picture.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $minutes > 0 ? 'private, max-age='.$minutes * 60 : 'private, no-store, max-age=0',
            'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex', 'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** @param list<string|null> $paths */
    public static function remove(array $paths): void
    {
        ($paths = array_values(array_filter($paths))) === [] || self::disk()->delete($paths);
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
