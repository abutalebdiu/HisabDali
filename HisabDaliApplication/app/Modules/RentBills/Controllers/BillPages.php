<?php

namespace App\Modules\RentBills\Controllers;

use App\Modules\MessMoney\Support\Months;
use App\Modules\Properties\Controllers\RentPages;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** What the pages of bills, money and dues of tenants (M55.03) share. Added by hand (batch 34). */
trait BillPages
{
    use RentPages;

    /** ?month=2026-11, never one that is still to come; else the running one. */
    private static function month(Request $request): string
    {
        $said = BanglaInput::digits($request->query('month', $request->input('month')));
        $now = substr(RentSettings::today(), 0, 7);

        return is_string($said) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $said) === 1 && $said <= $now ? $said : $now;
    }

    /** For rent_bills::partials.months. @return array{month: string, label: string, before: string, after: ?string} */
    private static function around(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');
        $after = $first->addMonth()->format('Y-m');

        return ['month' => $month, 'label' => Months::label($month), 'before' => $first->subMonth()->format('Y-m'), 'after' => $after <= substr(RentSettings::today(), 0, 7) ? $after : null];
    }

    private static function house(Request $request): ?string
    {
        $house = is_string($request->query('house')) ? Houses::find(self::business(), $request->query('house')) : null;

        return $house === null ? null : (string) $house->getKey();
    }

    private static function tenancy(mixed $id): RentTenancy
    {
        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return Tenancies::query(self::business())->with(['party', 'unit.house'])->findOrFail($id);
    }

    private static function bill(string $id): RentBill
    {
        return RentBills::find(self::business(), $id) ?? abort(404);
    }
}
