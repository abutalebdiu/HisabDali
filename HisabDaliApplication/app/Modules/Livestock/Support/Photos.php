<?php

namespace App\Modules\Livestock\Support;

use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Sellers\Support\SellerStores;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** M30.02 The picture of an animal, group or pond: drawn again as a smaller JPEG (place data is gone), on the private disk, shown only through its own route. Added by hand (batch 25). */
final class Photos
{
    /** The file is written before the rows; when they are refused it goes again. @param Closure(?string): LivestockUnit $do */
    public static function with(?UploadedFile $file, string $businessId, Closure $do): LivestockUnit
    {
        $path = $file === null ? null : self::store($file, $businessId);

        try {
            $unit = $do($path);
        } catch (\Throwable $e) {
            self::remove($path);
            throw $e;
        }

        // A form sent twice gives the first unit back; the second copy of the picture is not needed.
        $unit->photo_path === $path || self::remove($path);

        return $unit;
    }

    public static function show(LivestockUnit $unit): Response
    {
        abort_if($unit->photo_path === null || ! SellerStores::disk()->exists($unit->photo_path), 404);

        return SellerStores::disk()->response($unit->photo_path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function remove(?string $path): void
    {
        $path === null || DB::afterCommit(fn () => SellerStores::disk()->delete($path));
    }

    /** Path of the smaller copy. Also for more pictures of a cow (DairyCows, batch 35). @throws LivestockException photo */
    public static function store(UploadedFile $file, string $businessId): string
    {
        $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) LivestockSettings::get('photo_side'));
        $path = 'businesses/'.$businessId.'/livestock/'.Str::uuid7().'.jpg';

        if ($small === null || ! SellerStores::disk()->put($path, $small)) {
            throw new LivestockException('photo', [], 'photo');
        }

        return $path;
    }
}
