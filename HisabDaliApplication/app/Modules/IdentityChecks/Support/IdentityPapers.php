<?php

namespace App\Modules\IdentityChecks\Support;

use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\IdentityChecks\Models\IdentityPaper;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Security\SensitiveData;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M80.13 The pictures of an identity check. Each is turned the right way up
 * and drawn again as a smaller JPEG (place, camera and time that were hidden
 * in the file are gone), and encrypted before it touches the private disk.
 * There is no public address, and none for the person either: only an admin
 * who decides opens one, and IdentityCheckController writes every look into
 * the change log. Added by hand (batch 22).
 */
final class IdentityPapers
{
    /** What goes on the disk, not written yet. @throws IdentityException picture, small */
    public static function prepare(UploadedFile $file, string $kind): string
    {
        $words = ['paper' => (string) __('identity_checks.papers.'.$kind)];
        $picture = AdPicture::read((string) file_get_contents($file->getRealPath())) ?? throw new IdentityException('picture', $words, 'papers.'.$kind);

        if (max($picture->width(), $picture->height()) < (int) IdentitySettings::get('photo_least')) {
            throw new IdentityException('small', $words, 'papers.'.$kind);
        }

        return SensitiveData::encrypt($picture->jpeg((int) IdentitySettings::get('photo_side'), mark: false)['bytes']);
    }

    /** Inside the transaction that makes the check. @throws IdentityException picture */
    public static function put(IdentityCheck $check, string $kind, string $bytes): string
    {
        $path = 'platform/identity/'.$check->getKey().'/'.Str::uuid7().'.enc';

        if (! self::disk()->put($path, $bytes)) {
            throw new IdentityException('picture', ['paper' => (string) __('identity_checks.papers.'.$kind)], 'papers.'.$kind);
        }

        (new IdentityPaper)->forceFill(['identity_check_id' => $check->getKey(), 'kind' => $kind, 'file_path' => $path, 'created_at' => now()])->save();

        return $path;
    }

    /** All pictures of one check; the files go once the step is kept. Inside a transaction. */
    public static function purge(IdentityCheck $check): int
    {
        $paths = $check->papers()->pluck('file_path')->all();
        $check->papers()->delete();
        DB::afterCommit(fn () => self::remove($paths));

        return count($paths);
    }

    public static function show(?IdentityPaper $paper): Response
    {
        abort_if($paper === null || ! self::disk()->exists($paper->file_path), 404);

        return response(SensitiveData::decrypt((string) self::disk()->get($paper->file_path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="picture.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** @param list<string> $paths */
    public static function remove(array $paths): void
    {
        $paths === [] || self::disk()->delete($paths);
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
