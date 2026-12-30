<?php

namespace App\Modules\LaundryOrders\Support;

use App\Models\Business;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPhoto;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M43.01 The only writer of laundry_photos: clothes as they were taken in.
 * On the private disk, drawn again as a smaller JPEG so where and with what
 * it was taken is gone, shown only through a page that checks who asks, and
 * deleted some months after the clothes were given back. Added by hand
 * (batch 27).
 */
final class Photos
{
    /** @param list<UploadedFile> $files @throws OrderException photo, photos_many */
    public static function add(LaundryOrder $order, array $files, string $userId): int
    {
        $most = (int) LaundrySettings::get('photos');
        $paths = [];

        try {
            foreach (array_slice(array_values($files), 0, $most) as $file) {
                $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) LaundrySettings::get('photo_side'));
                $path = 'laundry/'.$order->business_id.'/'.now()->format('Y/m').'/'.Str::uuid7().'.jpg';

                if ($small === null || ! self::disk()->put($path, $small)) {
                    throw new OrderException('photo', [], 'photos');
                }

                $paths[$path] = strlen($small);
            }

            DB::transaction(function () use ($order, $paths, $most, $userId) {
                $row = Orders::lock($order);

                if (LaundryPhoto::query()->withoutGlobalScope('business')->where('order_id', $row->getKey())->count() + count($paths) > $most) {
                    throw new OrderException('photos_many', ['n' => Display::number($most)], 'photos');
                }

                foreach ($paths as $path => $bytes) {
                    (new LaundryPhoto)->forceFill(['order_id' => $row->getKey(), 'business_id' => $row->business_id, 'path' => $path, 'bytes' => $bytes, 'created_by' => $userId])->save();
                }

                $paths === [] || Audit::record('service.laundry.order.photos', $row->operation, summary: __('laundry_orders.audit.photos', ['code' => $row->code(), 'n' => count($paths)], 'bn'), business: $row->business_id);
            });
        } catch (\Throwable $e) {
            self::disk()->delete(array_keys($paths));

            throw $e;
        }

        return count($paths);
    }

    public static function remove(LaundryPhoto $photo): void
    {
        DB::transaction(function () use ($photo) {
            $order = $photo->order;
            $path = $photo->path;
            $photo->delete();
            Audit::record('service.laundry.order.photo_removed', $order->operation, summary: __('laundry_orders.audit.photo_removed', ['code' => $order->code()], 'bn'), business: $order->business_id);
            DB::afterCommit(fn () => self::disk()->delete($path));
        });
    }

    /** The picture itself, for one who may see the order. */
    public static function show(LaundryPhoto $photo): Response
    {
        abort_unless(self::disk()->exists($photo->path), 404);

        return self::disk()->response($photo->path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Every night: pictures of clothes given back (or called off) longer ago than the laundry keeps them. Returns how many went. */
    public static function purge(): int
    {
        $done = 0;

        foreach (\App\Support\Privacy\Retention::free(Business::query(), 'mobile_numbers', 'id')->whereIn('id', LaundryPhoto::query()->withoutGlobalScope('business')->select('business_id'))->get() as $business) {
            $until = CarbonImmutable::now('Asia/Dhaka')->subMonths((int) LaundrySettings::of($business)['photo_months'])->toDateString();
            $old = LaundryPhoto::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
                ->whereHas('order.operation', fn ($q) => $q->whereIn('status', [LaundryOrder::DELIVERED, LaundryOrder::CANCELLED])->where('ends_on', '<', $until))->limit(500)->get();

            foreach ($old as $photo) {
                self::disk()->delete($photo->path);
                $photo->delete();
                $done++;
            }
        }

        return $done;
    }

    /** The owner's account goes (AccountDeletion): so do the pictures of their businesses. */
    public static function forget(string $userId): void
    {
        $photos = LaundryPhoto::query()->withoutGlobalScope('business')->whereIn('business_id', Business::query()->where('owner_id', $userId)->where('status', 'closed')->select('id'));
        $paths = $photos->pluck('path')->all();
        $photos->delete();
        $paths === [] || DB::afterCommit(fn () => self::disk()->delete($paths));
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
