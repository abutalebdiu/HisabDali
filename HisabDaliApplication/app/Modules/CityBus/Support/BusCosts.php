<?php

namespace App\Modules\CityBus\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\CityBus\Models\BusCost;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Support\WrittenCosts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Trips\Support\TripSettings;
use App\Support\Display;
use Illuminate\Support\Collection;

/**
 * M40.03 The costs of a sheet: which heading each goes to (the same as the
 * costs of a trip's road), and fuel that is somewhere else already. Fuel of
 * the fuel book (M40.02) that was paid from an account or on credit is a cost
 * there and must not be written here again; one the driver paid out of the
 * day's cash is chosen here, and names the line of this sheet's voucher when
 * the day is closed. Reads only. Added by hand (batch 26).
 */
final class BusCosts
{
    /** Voucher lines of the costs, by kind. @return array<string, array<string, mixed>> @throws BusException no_heading */
    public static function lines(Business $business, BusSheet $sheet): array
    {
        $heads = TripSettings::heads($business);
        $lines = [];

        foreach (BusSettings::COSTS as $kind => $road) {
            $cost = SheetMath::cost($sheet, $kind);

            if ($cost === null || $cost->amount_paisa <= 0) {
                continue;
            }

            $head = $heads[$road] ?? throw new BusException('no_heading', [], 'costs');
            $lines[$kind] = ['line_kind' => 'account', 'side' => 'debit', 'account_id' => (string) $head->getKey(), 'asset_id' => (string) $sheet->asset_id, 'amount_paisa' => $cost->amount_paisa, 'meta' => ['cost' => $kind],
                'description' => mb_substr(self::word($kind).(blank($cost->note) ? '' : ': '.$cost->note), 0, 200)];
        }

        return $lines;
    }

    public static function word(string $kind, ?string $locale = 'bn'): string
    {
        return (string) __('city_bus.costs.'.$kind, [], $locale);
    }

    /** Words the fuel book must not take for fuel, though they stand on the same heading. @return list<string> */
    public static function notFuel(): array
    {
        return array_map(fn (string $kind) => self::word($kind), array_values(array_diff(array_keys(BusSettings::COSTS), ['fuel', 'other'])));
    }

    /** Fuel of the bus on that day the driver paid (or road money) that is in no books yet, and the one this sheet chose. @return array<string, string> fill id => words */
    public static function fills(BusSheet $sheet): array
    {
        $chosen = SheetMath::cost($sheet, 'fuel')?->fuel_fill_id;

        return self::ofDay($sheet)->filter(fn (FuelFill $f) => $f->mayLink() || (string) $f->getKey() === (string) $chosen)
            ->mapWithKeys(fn (FuelFill $f) => [(string) $f->getKey() => self::said($f)])->all();
    }

    /** Fuel of that day whose cost is in the books without this sheet: words for people. @return list<string> */
    public static function elsewhere(BusSheet $sheet): array
    {
        $own = $sheet->voucher_id;
        $day = $sheet->day->toDateString();
        $fills = self::ofDay($sheet)->filter(fn (FuelFill $f) => $f->isInBooks() && ($own === null || (string) $f->voucher_id !== (string) $own));
        $asset = $sheet->asset;

        if (! $asset instanceof Asset) {
            return [];
        }

        $lines = WrittenCosts::near($sheet->business ?? Business::query()->findOrFail($sheet->business_id), $asset, $day, 0)
            ->reject(fn (object $l) => $l->type === 'bus_day' || $fills->contains(fn (FuelFill $f) => (string) $f->voucher_id === $l->voucher_id));

        return [...$fills->map(self::said(...))->values()->all(), ...$lines->map(fn (object $l) => Display::digits($l->number).' · '.Money::show($l->amount))->values()->all()];
    }

    private static function said(FuelFill $f): string
    {
        return $f->filled_at->setTimezone('Asia/Dhaka')->format('H:i') === '00:00' ? Money::show($f->amount_paisa) : Display::digits($f->filled_at->setTimezone('Asia/Dhaka')->format('H:i')).' · '.Display::quantity($f->qty).' · '.Money::show($f->amount_paisa);
    }

    /** @return Collection<int, FuelFill> */
    private static function ofDay(BusSheet $sheet): Collection
    {
        return $sheet->asset_id === null ? collect() : FuelFill::query()->withoutGlobalScope('business')->where('business_id', $sheet->business_id)->standing()->where('asset_id', $sheet->asset_id)->where('filled_on', $sheet->day->toDateString())->with('voucher')->orderBy('filled_at')->get();
    }

    /** What a form asks for, over what was there. @param array<string, array{amount: int, bp: int, note: ?string}> $costs @return list<array<string, mixed>> rows of bus_costs, percent sums still open */
    public static function rows(array $costs, ?string $fill): array
    {
        $rows = [];

        foreach (array_keys(BusSettings::COSTS) as $kind) {
            $c = $costs[$kind] ?? [];
            $bp = in_array($kind, BusSettings::WAGES, true) ? (int) ($c['bp'] ?? 0) : 0;
            $amount = $bp > 0 ? 0 : (int) ($c['amount'] ?? 0);

            if ($bp > 0 || $amount > 0) {
                $rows[] = ['kind' => $kind, 'amount_paisa' => $amount, 'percent_bp' => $bp ?: null, 'note' => $c['note'] ?? null, 'fuel_fill_id' => $kind === 'fuel' ? $fill : null];
            }
        }

        return $rows;
    }

    /** The percents follow the tickets. */
    public static function follow(BusSheet $sheet): void
    {
        $sold = (int) $sheet->tickets()->sum('amount_paisa');

        $sheet->costs()->whereNotNull('percent_bp')->get()->each(fn (BusCost $c) => $c->forceFill(['amount_paisa' => SheetMath::part($sold, (int) $c->percent_bp)])->save());
        $sheet->unsetRelation('costs')->unsetRelation('tickets')->unsetRelation('rounds');
    }
}
