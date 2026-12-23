<?php

namespace App\Modules\FarmKnowledge\Support;

use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Models\KnowledgePhoto;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M27.03 The files of the pictures, on the private disk and drawn again as a smaller JPEG, so that the place and
 * the camera are gone; a very small one is kept beside it for lists. Versions of an entry share a file. Added by hand (batch 25), like ShopChats\Support\ChatPhotos.
 */
final class KnowledgePhotos
{
    /** @return array{path: string, width: int, height: int} */
    public static function store(UploadedFile $file): array
    {
        $picture = AdPicture::read((string) file_get_contents($file->getRealPath()));
        $large = $picture?->jpeg((int) KnowledgeSettings::get('photo_side'), mark: false);
        $path = 'platform/farm_knowledge/'.now()->format('Y').'/'.Str::uuid7().'.jpg';

        if ($large === null || ! self::disk()->put($path, $large['bytes']) || ! self::disk()->put(self::small($path), $picture->jpeg((int) KnowledgeSettings::get('photo_small'), mark: false)['bytes'])) {
            self::disk()->delete([$path, self::small($path)]);
            throw new KnowledgeException('photo', [], 'photo');
        }

        return ['path' => $path, 'width' => $large['width'], 'height' => $large['height']];
    }

    /** Take files away that no version uses any more. @param list<string> $paths */
    public static function sweep(array $paths): void
    {
        $gone = array_values(array_diff($paths, KnowledgePhoto::query()->whereIn('path', $paths)->pluck('path')->all()));
        $gone === [] || self::disk()->delete([...$gone, ...array_map(self::small(...), $gone)]);
    }

    /** The small one, for lists on a slow line, with ?s=1. */
    public static function show(KnowledgeEntry $entry, string $photoId): Response
    {
        $photo = $entry->photos()->whereKey($photoId)->first();
        abort_if($photo === null, 404);
        $path = request()->boolean('s') ? self::small($photo->path) : $photo->path;
        abort_unless(self::disk()->exists($path), 404);

        return self::disk()->response($path, null, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function small(string $path): string
    {
        return substr($path, 0, -4).'-s.jpg';
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
