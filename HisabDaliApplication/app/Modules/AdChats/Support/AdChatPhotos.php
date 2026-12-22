<?php

namespace App\Modules\AdChats\Support;

use App\Modules\AdChats\Models\AdChatMessage;
use App\Modules\AdChats\Models\AdChatPhoto;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\AdPicture;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** M80.06 The pictures of a talk on the private disk, drawn again by AdPicture: where and with what they were taken is gone, a file that is no picture is refused. Added by hand (batch 20). */
final class AdChatPhotos
{
    /** Written before the transaction, so that a failed one can take them away again. @param list<UploadedFile> $files @return list<string> paths @throws AdChatException photo */
    public static function store(array $files): array
    {
        $paths = [];

        foreach (array_slice(array_values($files), 0, (int) AdChatRules::get('photos')) as $file) {
            $picture = AdPicture::read((string) file_get_contents($file->getRealPath()));
            $path = 'platform/ad_chats/'.now()->format('Y/m').'/'.Str::uuid7().'.jpg';

            if ($picture === null || ! self::disk()->put($path, $picture->jpeg((int) AdChatRules::get('photo_side'), mark: false)['bytes'])) {
                self::remove($paths);
                throw new AdChatException('photo', field: 'photos');
            }

            $paths[] = $path;
        }

        return $paths;
    }

    /** @param list<string> $paths */
    public static function attach(AdChatMessage $message, array $paths): void
    {
        foreach ($paths as $path) {
            (new AdChatPhoto)->forceFill(['ad_chat_id' => $message->ad_chat_id, 'ad_chat_message_id' => $message->getKey(), 'path' => $path, 'created_at' => now()])->save();
        }
    }

    /** @param list<string> $paths */
    public static function remove(array $paths): void
    {
        $paths === [] || self::disk()->delete($paths);
    }

    /** The picture itself, for one who may see the talk. */
    public static function show(string $chatId, string $photoId): Response
    {
        $photo = AdChatPhoto::query()->where('ad_chat_id', $chatId)->find($photoId);
        abort_if($photo === null || ! self::disk()->exists($photo->path), 404);

        return self::disk()->response($photo->path, 'photo.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function disk(): Filesystem
    {
        return AdPhotos::disk();
    }
}
