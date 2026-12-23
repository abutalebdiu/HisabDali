<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Trips\Support\TripSettings;
use App\Modules\VehicleCosts\Support\VehicleMoney;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M40.02 Fuel that is a cost in the books already: lines of expenses and of
 * settled road money (M13, M13.17, M39.04) with this vehicle on them. They
 * are offered to a fill instead of a second voucher, and asked about when a
 * new cost looks the same. One line can hold several fills, never more than
 * its sum. Reads only. Added by hand (batch 25).
 */
final class WrittenCosts
{
    private const TYPES = ['expense', 'staff_settlement', 'bus_day'];

    /**
     * Lines with something left that no fill names yet, those nearest to the day first.
     *
     * @return Collection<int, object{id: string, voucher_id: string, number: string, type: string, day: string, heading: string, said: string, amount: int, left: int, whole: bool, operation_id: ?string}>
     */
    public static function near(Business $business, Asset $vehicle, string $day, ?int $days = null, ?string $lineId = null): Collection
    {
        $days ??= (int) FuelSettings::get('link_days');
        $at = CarbonImmutable::parse($day);
        $id = (string) $business->getKey();
        $rows = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('v.business_id', $id)->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', self::TYPES)->where('l.line_kind', 'account')->where('a.account_type', 'expense')->where('l.amount_paisa', '>', 0)
            ->whereRaw('coalesce(l.asset_id, v.asset_id) = ?', [$vehicle->getKey()])->whereBetween('v.voucher_date', [$at->subDays($days)->toDateString(), $at->addDays($days)->toDateString()])
            ->when($lineId !== null, fn ($q) => $q->where('l.id', $lineId))
            // Made with a fill, or the cost of a repair or a service.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fuel_fills as o')->whereColumn('o.voucher_id', 'v.id')->where('o.voucher_own', true))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vehicle_jobs as j')->whereColumn('j.expense_voucher_id', 'v.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('asset_service_logs as s')->whereColumn('s.voucher_id', 'v.id'))
            ->selectRaw("l.id, l.voucher_id, v.number, v.voucher_type as type, v.voucher_date as day, a.id as account_id, a.code, a.name_bn, a.name_en, l.description, v.notes, l.amount_paisa as amount, coalesce(l.operation_id, v.operation_id) as operation_id,
                (select coalesce(sum(f.amount_paisa), 0) from fuel_fills f where f.voucher_line_id = l.id and f.undone_at is null) as used,
                (select count(*) from voucher_lines x join accounts xa on xa.id = x.account_id where x.voucher_id = v.id and x.line_kind = 'account' and xa.account_type = 'expense') as costs")
            ->orderByRaw('abs(v.voucher_date - ?::date)', [$day])->orderByDesc('v.created_at')->orderBy('l.line_no')->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $head = (string) (TripSettings::heads($business)['fuel'] ?? null)?->getKey();
        $template = ChartTemplates::templateFor($business->type);
        // Costs of the road that say themselves they are something else (toll, ferry …).
        $others = collect(TripSettings::COSTS)->reject(fn (string $c) => in_array($c, ['fuel', 'other'], true))->map(fn (string $c) => (string) __('trips.costs.'.$c, [], 'bn'))
            // Batch 26 (M40.03): and those out of the day's money of a bus.
            ->merge(\App\Modules\CityBus\Support\BusCosts::notFuel())->all();

        return $rows->filter(fn (object $r) => self::isFuel($r, $head, $template, $others) && (int) $r->amount > (int) $r->used)->map(fn (object $r) => (object) [
            'id' => (string) $r->id, 'voucher_id' => (string) $r->voucher_id, 'number' => (string) $r->number, 'type' => (string) $r->type, 'day' => substr((string) $r->day, 0, 10),
            'heading' => (string) (app()->getLocale() === 'en' ? $r->name_en : $r->name_bn), 'said' => (string) ($r->description ?: $r->notes), 'amount' => (int) $r->amount, 'left' => (int) $r->amount - (int) $r->used,
            'whole' => (int) $r->costs === 1, 'operation_id' => $r->operation_id === null ? null : (string) $r->operation_id,
        ])->values();
    }

    /** One of them by its line, with the voucher held so that two fills cannot take the same money. @throws FuelException line */
    public static function take(Business $business, Asset $vehicle, string $day, string $lineId): object
    {
        $voucher = DB::table('voucher_lines')->where('id', $lineId)->value('voucher_id');

        if ($voucher !== null) {
            DB::table('vouchers')->where('id', $voucher)->where('business_id', $business->getKey())->lockForUpdate()->first();
        }

        return self::near($business, $vehicle, $day, null, $lineId)->first() ?? throw new FuelException('line', [], 'voucher_line_id');
    }

    /** Something that looks like the same cost: an expense of the same sum around that day, or the same fill again. Words for the question, or null. */
    public static function twin(Business $business, Asset $vehicle, string $day, string $kind, string $qty, int $amount, bool $costs): ?string
    {
        $line = $costs ? self::near($business, $vehicle, $day, (int) FuelSettings::get('double_days'))->first(fn (object $l) => $l->amount === $amount || $l->left === $amount) : null;

        if ($line !== null) {
            return (string) __('fuel_logs.twin.line', ['number' => $line->number, 'said' => $line->said ?: $line->heading]);
        }

        $same = FuelFill::query()->withoutGlobalScope('business')->standing()->where('asset_id', $vehicle->getKey())->where('filled_on', $day)->where('kind', $kind)->where('qty', $qty)->where('amount_paisa', $amount)->exists();

        return $same ? (string) __('fuel_logs.twin.fill') : null;
    }

    /** @param list<string> $others */
    private static function isFuel(object $r, string $head, string $template, array $others): bool
    {
        $said = mb_strtolower(trim((string) $r->description));
        $words = array_map(mb_strtolower(...), (array) FuelSettings::get('words'));

        if ($said !== '' && Str::startsWith($said, array_map(mb_strtolower(...), $others))) {
            return false;
        }

        return (string) $r->account_id === $head
            || VehicleMoney::kind('cost', (string) $r->code, $r->name_bn.' '.$r->name_en, '', false, $template) === 'fuel'
            || Str::contains($said.' '.mb_strtolower((string) $r->notes), $words);
    }
}
