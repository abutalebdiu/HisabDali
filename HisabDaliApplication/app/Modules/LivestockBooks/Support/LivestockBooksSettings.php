<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Business;
use App\Modules\FishSales\Support\SaleFollower;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\MilkBills\Support\BillFollower;
use Carbon\CarbonImmutable;

/** M30.02 Values of the money of animals and fish; config('hisabdali.livestock_books.…') wins over these. Added by hand (batch 25). */
final class LivestockBooksSettings
{
    /** Accounts of the vouchers (SystemAccounts; to confirm with the accountant, G4). */
    public const BOUGHT = '5980';

    public const FEED = '5981';

    public const CARE = '5982';

    public const SOLD = '4985';

    public const PRODUCE = '4986';

    public const DRAWINGS = '3020';

    /** Paid before the books began (batch 36; opening balance). */
    public const OPENING = '3030';

    public const DUE_IN = '1100';

    public const DUE_OUT = '2010';

    public const DEFAULTS = [
        // What an arat keeps back, and carriage, by the chart of accounts of the business.
        'commission' => ['farm' => '5290', 'shop' => '5290', 'service' => '5290', 'general' => '5290'],
        'transport' => ['farm' => '5200', 'shop' => '5120', 'service' => '5290', 'general' => '5120'],
        // What animals give, and the unit it is told in.
        'produce' => ['milk' => 'litre', 'eggs' => 'piece', 'dung' => 'kg', 'wool' => 'kg', 'other' => null],
        'units' => ['kg', 'litre', 'piece', 'maund', 'trip', 'bag'],
        // Kinds of fish on one form: shown at once, and at most.
        'fish_rows' => 3,
        'fish_rows_max' => 8,
        'heads_max' => 1000000,
        'reason_min' => 5,
        'per_page' => 25,
        'parties_max' => 500,
        // A weighing within so many days of the start tells the weight they began with.
        'start_days' => 7,
        'last_lines' => 50,
        // Classes with released(LivestockTrade $trade, string $reason, ?string $userId): called when a trade is taken back (batch 36).
        'followers' => [BillFollower::class, SaleFollower::class],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.livestock_books.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** Code of the commission or transport account on the chart of a business. */
    public static function account(Business $business, string $what): string
    {
        $codes = (array) self::get($what);

        return (string) ($codes[ChartTemplates::templateFor($business->type)] ?? $codes['general']);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
