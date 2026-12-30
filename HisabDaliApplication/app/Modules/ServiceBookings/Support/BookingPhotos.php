<?php

namespace App\Modules\ServiceBookings\Support;

use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\ServiceBookings\Models\BookingPhoto;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** M81.04 Pictures of what is wrong, on the private disk, drawn again by AdPicture: where and with what they were taken is gone, a file that is no picture is refused. Added by hand (batch 22). */
final class BookingPhotos
{
    /** Written before the transaction, so that a failed one can take them away again. @param list<UploadedFile> $files @return list<string> paths @throws BookingException photo */
    public static function store(array $files): array
    {
        $paths = [];

        foreach (array_slice(array_values($files), 0, (int) ServiceSettings::get('photos_max')) as $file) {
            $picture = AdPicture::read((string) file_get_contents($file->getRealPath()));
            $path = 'platform/service_bookings/'.now()->format('Y/m').'/'.Str::uuid7().'.jpg';

            if ($picture === null || ! self::disk()->put($path, $picture->jpeg((int) BookingRules::get('photo_side'), mark: false)['bytes'])) {
                self::remove($paths);
                throw new BookingException('photo', field: 'photos');
            }

            $paths[] = $path;
        }

        return $paths;
    }

    /** @param list<string> $paths */
    public static function attach(ServiceBooking $booking, array $paths): void
    {
        foreach (array_values($paths) as $i => $path) {
            (new BookingPhoto)->forceFill(['service_booking_id' => $booking->getKey(), 'file_path' => $path, 'position' => $i, 'created_at' => now()])->save();
        }
    }

    /** @param list<string> $paths */
    public static function remove(array $paths): void
    {
        $paths === [] || self::disk()->delete($paths);
    }

    /** The picture itself; the caller has checked who asks. */
    public static function show(ServiceBooking $booking, string $photoId): Response
    {
        $photo = Str::isUuid($photoId) ? $booking->photos()->whereKey($photoId)->first() : null;
        abort_if($photo === null || ! self::disk()->exists($photo->file_path), 404);

        return self::disk()->response($photo->file_path, 'photo.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** The nightly job: some months after the day of the work nobody needs them. @return int pictures */
    public static function purge(): int
    {
        $before = now('Asia/Dhaka')->subMonthsNoOverflow(max(1, (int) BookingRules::get('photos_months')))->toDateString();
        $gone = 0;

        BookingPhoto::query()->whereHas('booking', fn ($q) => \App\Support\Privacy\Retention::free($q, 'service_bookings', 'business_id', ['user_id'])->where('day', '<', $before))->chunkById(200, function ($photos) use (&$gone) {
            self::remove($photos->pluck('file_path')->all());
            $gone += BookingPhoto::query()->whereKey($photos->modelKeys())->delete();
        });

        return $gone;
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
