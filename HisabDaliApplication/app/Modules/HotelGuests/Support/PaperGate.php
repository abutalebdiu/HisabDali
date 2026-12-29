<?php

namespace App\Modules\HotelGuests\Support;

use App\Models\Business;
use App\Modules\HotelGuests\Models\HotelPaperGate;
use Illuminate\Support\Facades\DB;

/**
 * M69.03 May number and picture of a guest's identity paper be kept? The
 * plan says a lawyer has to look at the terms first, so the answer is no for
 * everybody until a super admin has written the opinion down on
 * /admin/hotel_papers (PaperGates). Asked by every step that writes or shows
 * a number or picture, not only by the pages. Taking papers away never asks.
 * Nothing is remembered between two questions. Added by hand (batch 41).
 */
final class PaperGate
{
    public static function open(Business $b): bool
    {
        return self::of($b) !== null;
    }

    /** What the opinion allows this hotel, or null while it is shut. */
    public static function of(Business $b): ?HotelPaperGate
    {
        return in_array('M69', $b->enabledModules(), true) ? self::row() : null;
    }

    /** Pictures too? */
    public static function pictures(Business $b): bool
    {
        return (bool) self::of($b)?->pictures;
    }

    /** @throws GuestException shut */
    public static function assertOpen(Business $b): HotelPaperGate
    {
        return self::of($b) ?? throw new GuestException('shut', [], 'form', 'hotel_papers');
    }

    /** Inside a transaction the row is held until it ends, so shutting waits for a paper that is being written, and one that begins later sees it shut. */
    public static function row(): ?HotelPaperGate
    {
        return HotelPaperGate::query()->notShut()->when(DB::transactionLevel() > 0, fn ($q) => $q->sharedLock())->first();
    }
}
