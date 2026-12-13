<?php

namespace App\Modules\SmsPacks\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Papers of a sender ID application (trade licence, the provider's form).
 * Added by hand: a small stand-in for the attachments of §3.0.16. Files sit
 * on the private disk SmsPackSettings "disk" ("local", storage/app/private)
 * under businesses/{business}/sms-sender-ids/{application}/{uuid}.{ext};
 * never on the public disk. The admin opens them only through
 * SenderIdReviewController::file, behind the SMS permission.
 */
final class SenderIdFiles
{
    public static function disk(): Filesystem
    {
        return Storage::disk((string) SmsPackSettings::get('disk'));
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, name: string, mime: string, size: int}>
     */
    public static function store(array $files, string $businessId, string $applicationId): array
    {
        $folder = 'businesses/'.$businessId.'/sms-sender-ids/'.$applicationId;
        $saved = [];

        foreach ($files as $file) {
            $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
            $path = self::disk()->putFileAs($folder, $file, Str::uuid7().'.'.$ext);

            if ($path === false) {
                self::remove($saved);

                throw new \RuntimeException('Sender ID file could not be stored.');
            }

            $saved[] = [
                'path' => $path,
                'name' => mb_substr($file->getClientOriginalName(), 0, 200),
                'mime' => (string) ($file->getMimeType() ?: $file->getClientMimeType()),
                'size' => (int) $file->getSize(),
            ];
        }

        return $saved;
    }

    /** Delete stored files again (the row was not saved). */
    public static function remove(array $files): void
    {
        foreach ($files as $file) {
            if (! empty($file['path'])) {
                self::disk()->delete($file['path']);
            }
        }
    }
}
