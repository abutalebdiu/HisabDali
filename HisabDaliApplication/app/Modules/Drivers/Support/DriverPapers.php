<?php

namespace App\Modules\Drivers\Support;

use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\DriverPaper;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Security\SensitiveData;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M37.02 The private pictures of drivers: photo, NID, licence and what a
 * guarantor signed. Each is drawn again as a smaller JPEG (what was hidden
 * in the file is gone) and encrypted before it touches the private disk.
 * There is no public address; DriverController checks who asks and writes
 * every look into the change log. Added by hand (batch 21).
 */
final class DriverPapers
{
    /** @return string the path @throws DriverException photo */
    public static function store(UploadedFile $file, string $businessId, string $field): string
    {
        $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) Drivers::setting('photo_side'));
        $path = 'businesses/'.$businessId.'/drivers/'.Str::uuid7().'.enc';

        if ($small === null || ! SellerStores::disk()->put($path, SensitiveData::encrypt($small))) {
            throw new DriverException('photo', [], $field);
        }

        return $path;
    }

    /** In place of the one of the same kind; the old file goes when the step is kept. Inside a transaction. */
    public static function put(Driver $driver, string $kind, string $path, string $userId, ?string $guarantorId = null): void
    {
        self::drop($driver, $kind, $guarantorId);
        (new DriverPaper)->forceFill(['business_id' => $driver->business_id, 'driver_id' => $driver->getKey(), 'guarantor_id' => $guarantorId, 'kind' => $kind, 'file_path' => $path, 'created_by' => $userId, 'created_at' => now()])->save();
    }

    /** @return bool there was one */
    public static function drop(Driver $driver, string $kind, ?string $guarantorId = null): bool
    {
        $paper = DriverPaper::query()->withoutGlobalScope('business')->where('driver_id', $driver->getKey())->where('kind', $kind)->where('guarantor_id', $guarantorId)->first();

        if ($paper === null) {
            return false;
        }

        $paper->delete();
        DB::afterCommit(fn () => self::remove($paper->file_path));

        return true;
    }

    /** Every picture of a driver, the guarantors' too. */
    public static function purge(Driver $driver): int
    {
        $papers = DriverPaper::query()->withoutGlobalScope('business')->where('driver_id', $driver->getKey())->get();
        DriverPaper::query()->withoutGlobalScope('business')->whereKey($papers->modelKeys())->delete();
        DB::afterCommit(fn () => $papers->each(fn (DriverPaper $p) => self::remove($p->file_path)));

        return $papers->count();
    }

    public static function show(DriverPaper $paper): Response
    {
        abort_unless(SellerStores::disk()->exists($paper->file_path), 404);

        return response(SensitiveData::decrypt((string) SellerStores::disk()->get($paper->file_path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="paper.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public static function remove(?string $path): void
    {
        $path === null || $path === '' || SellerStores::disk()->delete($path);
    }
}
