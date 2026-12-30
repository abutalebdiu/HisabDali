<?php

namespace App\Modules\Sellers\Support;

use App\Modules\Sellers\Models\SellerPaper;
use App\Modules\Sellers\Models\SellerProfile;
use App\Support\Security\SensitiveData;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * M15.01 The private files of an application: photo, NID, tax papers.
 * Added by hand (batch 10).
 *
 *  - put():      the file is encrypted (SensitiveData, the data key of
 *                M26.01) before it touches the disk, under
 *                businesses/{business}/seller/{uuid}.enc; the paper of the
 *                same kind before it becomes "replaced";
 *  - response(): decrypts and shows it inside the page only (no-store);
 *  - purge():    nightly, deletes the files replaced more than
 *                paper_keep_days ago; the rows stay.
 * There is no public link; the panel and admin controllers check who asks.
 */
final class SellerPapers
{
    public static function disk(): Filesystem
    {
        return Storage::disk((string) SellerSettings::get('paper_disk'));
    }

    /** Call inside a transaction; on a rollback the new file is left for the disk clean-up. */
    public static function put(SellerProfile $profile, string $kind, UploadedFile $file, ?string $userId): SellerPaper
    {
        $bytes = file_get_contents($file->getRealPath());

        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('Seller paper could not be read.');
        }

        $id = (string) Str::uuid7();
        $path = 'businesses/'.$profile->business_id.'/seller/'.$id.'.enc';

        if (! self::disk()->put($path, SensitiveData::encrypt($bytes))) {
            throw new RuntimeException('Seller paper could not be stored.');
        }

        SellerPaper::query()->where('seller_profile_id', $profile->getKey())->where('kind', $kind)->where('status', SellerPaper::ACTIVE)
            ->update(['status' => SellerPaper::REPLACED, 'replaced_at' => now(), 'updated_at' => now()]);

        $paper = new SellerPaper;
        $paper->forceFill([
            'id' => $id,
            'seller_profile_id' => $profile->getKey(),
            'kind' => $kind,
            'file_path' => $path,
            'mime' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'status' => SellerPaper::ACTIVE,
            'created_by' => $userId,
        ])->save();

        return $paper;
    }

    public static function response(SellerPaper $paper): Response
    {
        abort_if($paper->purged_at !== null || ! self::disk()->exists($paper->file_path), 404);

        $ext = match ($paper->mime) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        return response(SensitiveData::decrypt((string) self::disk()->get($paper->file_path)), 200, [
            'Content-Type' => $paper->mime,
            'Content-Disposition' => 'inline; filename="'.$paper->kind.'.'.$ext.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** Files replaced long ago are deleted. Returns how many. */
    public static function purge(): int
    {
        $before = now()->subDays((int) SellerSettings::get('paper_keep_days'));
        $count = 0;

        \App\Support\Privacy\Retention::free(SellerPaper::query(), 'documents')->where('status', SellerPaper::REPLACED)->whereNull('purged_at')->where('replaced_at', '<', $before)
            ->whereNotIn('seller_profile_id', \App\Modules\DataRetention\Support\Holds::held(\Illuminate\Support\Facades\DB::table('seller_profiles'), 'documents', 'business_id')->select('id'))
            ->chunkById(200, function ($papers) use (&$count) {
                foreach ($papers as $paper) {
                    self::disk()->delete($paper->file_path);
                    $paper->forceFill(['purged_at' => now()])->save();
                    $count++;
                }
            });

        return $count;
    }
}
