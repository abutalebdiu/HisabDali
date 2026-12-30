<?php

namespace App\Modules\LaundryClaims\Support;

use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** M43.05 The picture of a claim on the private disk, drawn again as a smaller JPEG (where and with what it was taken is gone); it goes so many months after the claim was closed. Added by hand (batch 27). */
final class ClaimPhotos
{
    /** Written before the transaction; remove() it when that fails. @throws ClaimException photo */
    public static function store(string $businessId, UploadedFile $file): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $small = SellerStores::redraw($bytes, (int) LaundrySettings::get('photo_side'));
        $path = 'businesses/'.$businessId.'/laundry_claims/'.Str::uuid7().'.'.($small !== null ? 'jpg' : ($file->guessExtension() ?: 'jpg'));

        if (($small === null && function_exists('imagecreatefromstring')) || ! SellerStores::disk()->put($path, $small ?? $bytes)) {
            throw new ClaimException('photo', [], 'photo');
        }

        return $path;
    }

    public static function remove(?string $path): void
    {
        $path === null || SellerStores::disk()->delete($path);
    }

    public static function show(LaundryClaim $claim): Response
    {
        abort_if($claim->photo_path === null || ! SellerStores::disk()->exists($claim->photo_path), 404);

        return SellerStores::disk()->response($claim->photo_path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Every night. Returns how many went. */
    public static function purge(): int
    {
        $gone = 0;
        \App\Support\Privacy\Retention::free(LaundryClaim::query()->withoutGlobalScope('business'), 'mobile_numbers', 'business_id')->whereNotNull('photo_path')->where('closed_at', '<', now()->subMonths((int) LaundrySettings::get('claim_photo_months')))
            ->eachById(function (LaundryClaim $claim) use (&$gone) {
                self::remove($claim->photo_path);
                $claim->forceFill(['photo_path' => null])->save();
                $gone++;
            });

        return $gone;
    }

    /** The owner deletes the account: the pictures of the closed businesses go. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');

        foreach (DB::table('laundry_claims')->whereIn('business_id', $closed)->whereNotNull('photo_path')->pluck('photo_path', 'id') as $id => $path) {
            self::remove($path);
            DB::table('laundry_claims')->where('id', $id)->update(['photo_path' => null]);
        }
    }
}
