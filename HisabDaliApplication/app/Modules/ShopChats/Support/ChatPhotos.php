<?php

namespace App\Modules\ShopChats\Support;

use App\Modules\Sellers\Support\SellerStores;
use App\Modules\ShopChats\Models\ShopChatMessage;
use App\Modules\ShopChats\Models\ShopChatPhoto;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M20.04 The pictures of a talk on the private disk, kept as those of
 * complaints are: drawn again as a smaller JPEG, so where and with what
 * they were taken is gone; a file that is no picture is refused. Added by
 * hand (batch 17).
 */
final class ChatPhotos
{
    /** Written before the transaction, so that a failed one can take them away again. @param list<UploadedFile> $files @return list<string> paths */
    public static function store(array $files): array
    {
        $paths = [];

        foreach (array_slice(array_values($files), 0, (int) ChatSettings::get('photos')) as $file) {
            $bytes = (string) file_get_contents($file->getRealPath());
            $small = SellerStores::redraw($bytes, (int) ChatSettings::get('photo_side'));
            $path = 'platform/shop_chats/'.now()->format('Y/m').'/'.Str::uuid7().'.'.($small !== null ? 'jpg' : ($file->guessExtension() ?: 'jpg'));

            if (($small === null && function_exists('imagecreatefromstring')) || ! self::disk()->put($path, $small ?? $bytes)) {
                self::remove($paths);
                throw new ChatException('photo', [], 'photos');
            }

            $paths[] = $path;
        }

        return $paths;
    }

    /** @param list<string> $paths */
    public static function attach(ShopChatMessage $message, array $paths): void
    {
        foreach ($paths as $path) {
            (new ShopChatPhoto)->forceFill(['shop_chat_id' => $message->shop_chat_id, 'shop_chat_message_id' => $message->getKey(), 'path' => $path, 'created_at' => now()])->save();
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
        $photo = ShopChatPhoto::query()->where('shop_chat_id', $chatId)->find($photoId);
        abort_if($photo === null || ! self::disk()->exists($photo->path), 404);

        return self::disk()->response($photo->path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
