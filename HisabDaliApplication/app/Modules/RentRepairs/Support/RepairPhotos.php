<?php

namespace App\Modules\RentRepairs\Support;

use App\Modules\HomeMoney\Support\HomeMoneyException;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\Properties\Support\RentException;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\RentRepairs\Models\RentRepairPhoto;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Security\SensitiveData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * M55.06 Pictures of a repair, before and after. Kept the way the receipts of
 * a home are (HomeMoney\Support\Receipts): drawn again as a smaller JPEG,
 * encrypted, on the private disk; only show() gives one. The picture of a
 * receipt hangs on the entry of the cost itself. Added by hand (batch 34).
 */
final class RepairPhotos
{
    /** Pictures of one repair at most. */
    public const MOST = 12;

    /** @throws RentException photo, photos_max */
    public static function add(RentRepair $repair, UploadedFile $file, string $kind, string $userId): RentRepairPhoto
    {
        try {
            $path = Receipts::keep($file, (string) $repair->business_id);
        } catch (HomeMoneyException) {
            throw new RentException('photo', [], 'photo', 'rent_repairs');
        }

        try {
            return DB::transaction(function () use ($repair, $path, $kind, $userId) {
                [, $row] = Repairs::fresh($repair);
                $row->photos()->count() < self::MOST || throw new RentException('photos_max', ['n' => Display::number(self::MOST)], 'photo', 'rent_repairs');
                $photo = new RentRepairPhoto;
                $photo->forceFill(['business_id' => $row->business_id, 'repair_id' => $row->getKey(), 'kind' => in_array($kind, RentRepairPhoto::KINDS, true) ? $kind : 'before', 'path' => $path, 'created_by' => $userId, 'created_at' => now()])->save();

                return $photo;
            });
        } catch (Throwable $e) {
            Receipts::drop($path);

            throw $e;
        }
    }

    public static function remove(RentRepair $repair, RentRepairPhoto $photo): void
    {
        DB::transaction(function () use ($repair, $photo) {
            $photo->delete();
            Audit::record('home.rent.repair.photo_removed', $repair, summary: __('rent_repairs.audit.photo_removed', [], 'bn'), business: (string) $repair->business_id);
            DB::afterCommit(fn () => self::drop([$photo->path]));
        });
    }

    /** The caller has checked who asks. */
    public static function show(RentRepairPhoto $photo): Response
    {
        abort_unless(Receipts::disk()->exists($photo->path), 404);

        return response(SensitiveData::decrypt((string) Receipts::disk()->get($photo->path)), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline; filename="repair.jpg"']);
    }

    /** @param list<string> $paths */
    public static function drop(array $paths): void
    {
        $paths === [] || Receipts::disk()->delete($paths);
    }
}
