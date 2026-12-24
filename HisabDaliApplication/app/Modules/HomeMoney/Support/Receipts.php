<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\HomeMoney\Models\HomeReceipt;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Security\SensitiveData;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M52.01 The picture of a receipt beside an entry of a home, one for each.
 * On the private disk like the pictures of a talk (ChatPhotos): drawn again
 * as a smaller JPEG, so where it was taken is gone; and encrypted, because a
 * prescription or a bill tells more than the entry. Only show() gives it.
 * Added by hand (batch 32).
 */
final class Receipts
{
    /** Written before the transaction; take it away with drop() when that fails. */
    public static function keep(?UploadedFile $file, string $businessId): ?string
    {
        if ($file === null) {
            return null;
        }

        $jpeg = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) HomeMoneySettings::get('photo_side'));
        $path = 'businesses/'.$businessId.'/home_receipts/'.now('Asia/Dhaka')->format('Y/m').'/'.Str::uuid7().'.enc';

        if ($jpeg === null || ! self::disk()->put($path, SensitiveData::encrypt($jpeg))) {
            throw new HomeMoneyException('photo', field: 'photo');
        }

        return $path;
    }

    public static function attach(Voucher $voucher, ?string $path, ?string $userId): void
    {
        if ($path === null) {
            return;
        }

        $old = HomeReceipt::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
        $old?->delete();
        (new HomeReceipt)->forceFill(['business_id' => $voucher->business_id, 'voucher_id' => $voucher->getKey(), 'path' => $path, 'created_by' => $userId, 'created_at' => now()])->save();
        $old === null || DB::afterCommit(fn () => self::drop($old->path));
    }

    /** The picture goes along when an entry is put right. */
    public static function move(Voucher $from, Voucher $to): void
    {
        HomeReceipt::withoutGlobalScope('business')->where('voucher_id', $from->getKey())->update(['voucher_id' => $to->getKey()]);
    }

    public static function drop(?string $path): void
    {
        $path === null || self::disk()->delete($path);
    }

    public static function has(Voucher $voucher): bool
    {
        return HomeReceipt::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->exists();
    }

    /** The caller has checked who asks. */
    public static function show(Voucher $voucher): Response
    {
        $row = HomeReceipt::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
        abort_if($row === null || ! self::disk()->exists($row->path), 404);

        return response(SensitiveData::decrypt((string) self::disk()->get($row->path)), 200, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline; filename="receipt.jpg"',
        ]);
    }

    /** The owner's account goes (AccountDeletion): so do the pictures of their closed books. */
    public static function forget(string $userId): void
    {
        $rows = HomeReceipt::withoutGlobalScope('business')->whereIn('business_id', Business::query()->where('owner_id', $userId)->where('status', 'closed')->select('id'));
        $paths = $rows->pluck('path')->all();
        $rows->delete();
        $paths === [] || DB::afterCommit(fn () => self::disk()->delete($paths));
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
