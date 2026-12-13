<?php

namespace App\Modules\Lots\Support;

use App\Modules\Stock\Support\StockException;

/**
 * A lot rule the server refuses (M09.03, M08.02). Extends StockException so
 * every screen that already shows a stock refusal shows this one too; the
 * message comes from lang lots.errors.<reason>.
 */
class LotException extends StockException
{
    public const LOT_SHORT = 'lot_short';                       // MSG-M09.03-13 (INSUFFICIENT_STOCK naming the lot)

    public const NO_LOT_SHORT = 'no_lot_short';                 // "লট ছাড়া" stock does not cover the line

    public const LOT_VOID = 'lot_void';                         // MSG-M09.03-15

    public const LOT_OTHER_ITEM = 'lot_other_item';

    public const EXPIRED_NOT_CONFIRMED = 'expired_not_confirmed'; // MSG-M09.03-01

    public const EXPIRY_REQUIRED = 'expiry_required';           // MSG-M09.03-03

    public const EXPIRY_TOO_FAR = 'expiry_too_far';             // MSG-M09.03-04

    public const EXPIRY_BEFORE_LOT = 'expiry_before_lot';

    public const MADE_AFTER_LOT = 'made_after_lot';

    public const DATE_INVALID = 'date_invalid';

    public const UNIT = 'unit';                                  // a unit without a known factor (BR-UNIT-01)

    public const LOT_NO_INVALID = 'lot_no_invalid';

    public const ID_CONFLICT = 'id_conflict';                   // FR-ID-02

    public const VERSION_CONFLICT = 'version_conflict';         // FR-ID-05

    public const NOT_HARVEST_LOT = 'not_harvest_lot';           // MSG-M08.02-07

    public const SPLIT_WHOLE = 'split_whole';                   // MSG-M08.02-04

    public const SPLIT_SHORT = 'split_short';                   // FR-M08.02-12

    public const TRACK_OFF_BLOCKED = 'track_off_blocked';       // MSG-M09.03-07

    public const NEEDS_TRACK_STOCK = 'needs_track_stock';

    public const NEEDS_TRACK_LOTS = 'needs_track_lots';

    public function userMessage(): string
    {
        return __('lots.errors.'.$this->reason, $this->values);
    }
}
