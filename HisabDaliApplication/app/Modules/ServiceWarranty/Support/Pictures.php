<?php

namespace App\Modules\ServiceWarranty\Support;

use App\Modules\ServiceBookings\Support\BookingPhotos;
use Symfony\Component\HttpFoundation\Response;

/** M81.13 A picture of a claim or of a thing on a list, for one the caller has found to be allowed. They are written by BookingPhotos::store: private disk, drawn again. Added by hand (batch 24). */
final class Pictures
{
    public static function show(?string $path): Response
    {
        abort_if($path === null || ! BookingPhotos::disk()->exists($path), 404);

        return BookingPhotos::disk()->response($path, 'photo.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff']);
    }
}
