<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Models\FurnitureOrderPhoto;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** M71.01 Pictures of the design of an order, on the private disk: drawn again as a smaller JPEG, so where and with what they were taken is gone (pattern ShopChats\Support\ChatPhotos). Up to four for an order. Added by hand (batch 42). */
final class OrderPhotos
{
    /** @param list<UploadedFile> $files @throws FurnitureException photo, photos_many */
    public static function add(FurnitureOrder $order, array $files, string $userId): void
    {
        $paths = self::store($order, $files);

        try {
            DB::transaction(function () use ($order, $paths, $userId) {
                $row = FurnitureOrders::lock($order);
                $most = (int) FurnitureSettings::get('photos');
                $row->photos()->count() + count($paths) > $most && throw new FurnitureException('photos_many', ['n' => Display::number($most)], 'photos');

                foreach ($paths as $path) {
                    (new FurnitureOrderPhoto)->forceFill(['order_id' => $row->getKey(), 'business_id' => $row->business_id, 'path' => $path, 'created_by' => $userId])->save();
                }

                self::noted($row);
            });
        } catch (Throwable $e) {
            self::remove($paths);

            throw $e;
        }
    }

    public static function drop(FurnitureOrder $order, string $photoId): void
    {
        $photo = self::find($order, $photoId);
        $photo->delete();
        self::remove([$photo->path]);
        self::noted($order);
    }

    /** The picture itself, for one who may see the order. */
    public static function show(FurnitureOrder $order, string $photoId): Response
    {
        $photo = self::find($order, $photoId);
        abort_unless(self::disk()->exists($photo->path), 404);

        return self::disk()->response($photo->path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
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

    /** Written before the transaction, so that a failed one can take them away again. @param list<UploadedFile> $files @return list<string> @throws FurnitureException photo */
    private static function store(FurnitureOrder $order, array $files): array
    {
        $paths = [];

        foreach (array_slice(array_values($files), 0, (int) FurnitureSettings::get('photos') + 1) as $file) {
            $bytes = (string) file_get_contents($file->getRealPath());
            $small = SellerStores::redraw($bytes, (int) FurnitureSettings::get('photo_side'));
            $path = 'businesses/'.$order->business_id.'/furniture_orders/'.Str::uuid7().'.'.($small !== null ? 'jpg' : ($file->guessExtension() ?: 'jpg'));

            if (($small === null && function_exists('imagecreatefromstring')) || ! self::disk()->put($path, $small ?? $bytes)) {
                self::remove($paths);
                throw new FurnitureException('photo', [], 'photos');
            }

            $paths[] = $path;
        }

        return $paths;
    }

    private static function noted(FurnitureOrder $order): void
    {
        Audit::record('commerce.furniture.order.photos', $order->operation, summary: __('furniture_orders.audit.photos', ['code' => $order->code()], 'bn'), business: (string) $order->business_id);
    }

    private static function find(FurnitureOrder $order, string $photoId): FurnitureOrderPhoto
    {
        return (Str::isUuid($photoId) ? $order->photos()->find($photoId) : null) ?? abort(404);
    }
}
