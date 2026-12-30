<?php

namespace App\Modules\SafeDeals\Support;

use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\SafeDeals\Models\SafeDealPhoto;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** M80.18 Pictures of a deal on the private disk, drawn again so that where and with what they were taken is gone; the two and the admins see them. The way of AdChats\Support\AdChatPhotos. Added by hand (batch 48). */
final class SafeDealPhotos
{
    /** The files are written first; when the step fails they go again. @param list<UploadedFile> $files @param callable(list<string>): mixed $do @throws SafeDealException photo */
    public static function with(array $files, callable $do): mixed
    {
        $paths = [];

        try {
            foreach (array_slice(array_values($files), 0, (int) SafeDealSettings::get('photos')) as $file) {
                $picture = AdPicture::read((string) file_get_contents($file->getRealPath()));
                $path = 'platform/safe_deals/'.now()->format('Y/m').'/'.Str::uuid7().'.jpg';

                if ($picture === null || ! self::disk()->put($path, $picture->jpeg((int) SafeDealSettings::get('photo_side'), mark: false)['bytes'])) {
                    throw new SafeDealException('photo', field: 'photos');
                }

                $paths[] = $path;
            }

            return $do($paths);
        } catch (Throwable $e) {
            self::remove($paths);
            throw $e;
        }
    }

    /** @param list<string> $paths */
    public static function attach(string $dealId, ?string $troubleId, string $side, array $paths): void
    {
        foreach ($paths as $path) {
            (new SafeDealPhoto)->forceFill(['safe_deal_id' => $dealId, 'safe_deal_trouble_id' => $troubleId, 'side' => $side, 'path' => $path, 'created_at' => now()])->save();
        }
    }

    /** @param list<string> $paths */
    public static function remove(array $paths): void
    {
        $paths === [] || self::disk()->delete($paths);
    }

    public static function show(string $dealId, string $photoId): Response
    {
        $photo = SafeDealPhoto::query()->where('safe_deal_id', $dealId)->find($photoId);
        abort_if($photo === null || ! self::disk()->exists($photo->path), 404);

        return self::disk()->response($photo->path, 'photo.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff']);
    }

    private static function disk(): Filesystem
    {
        return AdPhotos::disk();
    }
}
