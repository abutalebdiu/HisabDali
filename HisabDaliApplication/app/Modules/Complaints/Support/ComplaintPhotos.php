<?php

namespace App\Modules\Complaints\Support;

use App\Modules\Complaints\Models\ComplaintMessage;
use App\Modules\Complaints\Models\ComplaintPhoto;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M20.01 The pictures of a complaint on the private disk. Each is drawn
 * again as a smaller JPEG, so where and with what it was taken is gone; a
 * file that is no picture is refused. Added by hand (batch 15).
 */
final class ComplaintPhotos
{
    /**
     * Files written before the transaction, so that a failed one can be taken away again.
     *
     * @param  list<UploadedFile>  $files
     * @return list<string> paths
     */
    public static function store(array $files): array
    {
        $paths = [];

        foreach (array_slice(array_values($files), 0, (int) ComplaintSettings::get('photos')) as $file) {
            $bytes = (string) file_get_contents($file->getRealPath());
            $small = SellerStores::redraw($bytes, (int) ComplaintSettings::get('photo_side'));

            if ($small === null && function_exists('imagecreatefromstring')) {
                self::remove($paths);
                throw new ComplaintException('photo', [], 'photos');
            }

            $path = 'platform/complaints/'.now()->format('Y/m').'/'.Str::uuid7().'.'.($small !== null ? 'jpg' : ($file->guessExtension() ?: 'jpg'));

            if (! self::disk()->put($path, $small ?? $bytes)) {
                self::remove($paths);
                throw new ComplaintException('photo', [], 'photos');
            }

            $paths[] = $path;
        }

        return $paths;
    }

    /** Copies of pictures that lie on the same disk for something else (M81.13, batch 24): each goes with its own. One that is gone is left out. @param list<string> $from @return list<string> paths */
    public static function copies(array $from): array
    {
        $paths = [];

        foreach ($from as $path) {
            $to = 'platform/complaints/'.now()->format('Y/m').'/'.Str::uuid7().'.jpg';
            self::disk()->exists($path) && self::disk()->copy($path, $to) && $paths[] = $to;
        }

        return $paths;
    }

    /** @param list<string> $paths */
    public static function attach(ComplaintMessage $message, array $paths): void
    {
        foreach ($paths as $path) {
            (new ComplaintPhoto)->forceFill(['complaint_id' => $message->complaint_id, 'complaint_message_id' => $message->getKey(), 'path' => $path, 'created_at' => now()])->save();
        }
    }

    /** @param list<string> $paths */
    public static function remove(array $paths): void
    {
        $paths === [] || self::disk()->delete($paths);
    }

    /** The picture itself, for one who may see the complaint; never of a note of HisabDali's own. */
    public static function show(string $complaintId, string $photoId, bool $support = false): Response
    {
        $photo = ComplaintPhoto::query()->where('complaint_id', $complaintId)->with('message')->find($photoId);
        abort_if($photo === null || (! $support && $photo->message?->action === ComplaintMessage::NOTE) || ! self::disk()->exists($photo->path), 404);

        return self::disk()->response($photo->path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
