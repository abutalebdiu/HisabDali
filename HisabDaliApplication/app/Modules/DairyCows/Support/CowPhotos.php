<?php

namespace App\Modules\DairyCows\Support;

use App\Modules\DairyCows\Models\DairyCowPhoto;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Photos;
use App\Modules\Livestock\Support\Units;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M58.01 Up to six pictures of a cow. The first is the cover, which is the
 * picture of the animal itself (livestock_units.photo_path, Livestock's
 * Photos); the others are rows of dairy_cow_photos. All are drawn again
 * without place data and shown only through a route with the right to see the
 * animals. The only writer of dairy_cow_photos. Added by hand (batch 35).
 */
final class CowPhotos
{
    /** The others, oldest first. @return Collection<int, DairyCowPhoto> */
    public static function of(LivestockUnit $cow): Collection
    {
        return DairyCowPhoto::query()->withoutGlobalScope('business')->where('livestock_unit_id', $cow->getKey())->orderBy('created_at')->orderBy('id')->get();
    }

    /** How many more may come. */
    public static function room(LivestockUnit $cow): int
    {
        return max(0, (int) DairySettings::get('photos') - self::of($cow)->count() - ($cow->photo_path === null ? 0 : 1));
    }

    /**
     * @param  list<UploadedFile>  $files
     *
     * @throws DairyException photos; and "photo" of Livestock when one cannot be read
     */
    public static function add(LivestockUnit $cow, array $files, ?string $userId): int
    {
        $paths = [];

        try {
            foreach ($files as $file) {
                $paths[] = Photos::store($file, (string) $cow->business_id);
            }

            DB::transaction(function () use ($cow, $paths, $userId) {
                $row = Heads::lock($cow);

                if (count($paths) > self::room($row)) {
                    throw new DairyException('photos', ['n' => \App\Support\Display::number((int) DairySettings::get('photos'))], 'photos');
                }

                foreach ($paths as $path) {
                    if ($row->photo_path === null) {
                        Units::cover($row, $path);

                        continue;
                    }

                    (new DairyCowPhoto)->forceFill(['business_id' => $row->business_id, 'livestock_unit_id' => $row->getKey(), 'path' => $path, 'created_by' => $userId])->save();
                }

                $cow->setRawAttributes(['photo_path' => $row->photo_path] + $cow->getAttributes(), true);
            });
        } catch (\Throwable $e) {
            SellerStores::disk()->delete($paths);
            throw $e;
        }

        return count($paths);
    }

    /** This one to the front; the old cover takes its place. */
    public static function first(LivestockUnit $cow, DairyCowPhoto $photo): void
    {
        DB::transaction(function () use ($cow, $photo) {
            $row = Heads::lock($cow);
            $one = DairyCowPhoto::query()->withoutGlobalScope('business')->where('livestock_unit_id', $row->getKey())->whereKey($photo->getKey())->lockForUpdate()->firstOrFail();
            $old = $row->photo_path;
            Units::cover($row, $one->path);
            $old === null ? $one->delete() : $one->forceFill(['path' => $old])->save();
        });
    }

    /** One goes; without a photo the cover, and the next one takes its place. */
    public static function remove(LivestockUnit $cow, ?DairyCowPhoto $photo): void
    {
        DB::transaction(function () use ($cow, $photo) {
            $row = Heads::lock($cow);

            if ($photo !== null) {
                $one = DairyCowPhoto::query()->withoutGlobalScope('business')->where('livestock_unit_id', $row->getKey())->whereKey($photo->getKey())->lockForUpdate()->firstOrFail();
                $one->delete();
                Photos::remove($one->path);

                return;
            }

            $old = $row->photo_path;
            $next = self::of($row)->first();
            Units::cover($row, $next?->path);
            $next?->delete();
            Photos::remove($old);
        });
    }

    public static function show(DairyCowPhoto $photo): Response
    {
        abort_unless(SellerStores::disk()->exists($photo->path), 404);

        return SellerStores::disk()->response($photo->path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }
}
