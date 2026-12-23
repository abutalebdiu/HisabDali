<?php

namespace App\Modules\QrMessages\Support;

use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Models\QrMessageLine;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** M35.04 The picture of a message on the private disk, drawn again by AdPicture as those of talks about ads are: where, when and with what it was taken is gone. Added by hand (batch 23). */
final class QrMessagePhotos
{
    /** Written before the transaction, so that a failed one can take it away again. @throws QrMessageException photo */
    public static function store(?UploadedFile $file): ?string
    {
        if ($file === null) {
            return null;
        }

        $picture = AdPicture::read((string) file_get_contents($file->getRealPath()));
        $path = 'platform/qr_messages/'.now()->format('Y/m').'/'.Str::uuid7().'.jpg';

        if ($picture === null || ! self::disk()->put($path, $picture->jpeg((int) QrMessageSettings::get('photo_side'), mark: false)['bytes'])) {
            throw new QrMessageException('photo', field: 'photo');
        }

        return $path;
    }

    /** @param list<string|null> $paths */
    public static function remove(array $paths): void
    {
        $paths = array_values(array_filter($paths));
        $paths === [] || self::disk()->delete($paths);
    }

    /** The picture itself, for one who may see the message. */
    public static function show(QrMessage $message, string $lineId): Response
    {
        $path = QrMessageLine::withoutGlobalScope('business')->where('qr_message_id', $message->getKey())->find($lineId)?->photo_path;
        abort_if($path === null || ! self::disk()->exists($path), 404);

        return self::disk()->response($path, 'photo.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function disk(): Filesystem
    {
        return AdPhotos::disk();
    }
}
