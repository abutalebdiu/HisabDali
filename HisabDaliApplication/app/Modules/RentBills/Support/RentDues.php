<?php

namespace App\Modules\RentBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M55.03 Who owes how much and since when; late after the day that was agreed. Worked out from the books, it only reads. Added by hand (batch 34). */
final class RentDues
{
    /**
     * Everybody who owes, by house, who owes longest first.
     *
     * @return Collection<int, object{tenancy: RentTenancy, due: int, before: int, open: list<array<string, mixed>>, since: ?string, late: bool, days: int, months: int}>
     */
    public static function rows(Business $business, ?string $house = null, bool $lateOnly = false): Collection
    {
        $accounts = array_filter(RentBills::accounts($business), fn (array $a) => $a['due'] > 0);

        if ($accounts === []) {
            return collect();
        }

        return self::tenancies($business, array_keys($accounts))->map(fn (RentTenancy $t) => self::row($t, $accounts[RentBooks::key($t)]))
            ->filter(fn (object $r) => ($house === null || (string) $r->tenancy->unit->house_id === $house) && (! $lateOnly || $r->late))
            ->sortBy(fn (object $r) => [$r->since ?? '0', -$r->due])->values();
    }

    /** @param array{due: int, before: int, open: list<array<string, mixed>>} $account */
    public static function row(RentTenancy $tenancy, array $account): object
    {
        $today = RentSettings::today();
        // What stood before the first bill has no day of its own: it is late.
        $since = $account['before'] > 0 ? null : ($account['open'][0]['day'] ?? null);
        $late = $account['due'] > 0 && ($account['before'] > 0 || ($since !== null && $since < $today));

        return (object) ['tenancy' => $tenancy, 'due' => $account['due'], 'before' => $account['before'], 'open' => $account['open'], 'since' => $since, 'late' => $late,
            'days' => $late && $since !== null ? (int) CarbonImmutable::parse($since)->diffInDays(CarbonImmutable::parse($today)) : 0, 'months' => count(array_unique(array_column($account['open'], 'month')))];
    }

    /** One tenancy for each account (person and unit): the one of now, else the last. @param list<string>|null $keys @return Collection<int, RentTenancy> */
    public static function tenancies(Business $business, ?array $keys = null): Collection
    {
        return Tenancies::query($business)->when($keys !== null, fn ($q) => $q->whereIn('party_id', array_unique(array_map(fn ($k) => explode('|', $k)[0], $keys))))->with(['party', 'unit.house'])->orderByRaw('until_on is not null')->orderByDesc('until_on')->orderByDesc('from_on')->get()
            ->filter(fn (RentTenancy $t) => $keys === null || in_array(RentBooks::key($t), $keys, true))->unique(fn (RentTenancy $t) => RentBooks::key($t))->values();
    }

    /**
     * Money of tenants that was written on a general page, without a unit: it
     * counts for the person, but for no bill. Below 0 = taken.
     *
     * @return array<string, int> party id => paisa
     */
    public static function loose(Business $business): array
    {
        $loose = array_filter(RentBooks::dues($business), fn (string $k) => str_ends_with($k, '|'), ARRAY_FILTER_USE_KEY);
        $tenants = $loose === [] ? [] : Tenancies::query($business)->whereIn('party_id', array_map(fn ($k) => rtrim($k, '|'), array_keys($loose)))->pluck('party_id')->flip()->all();

        return collect($loose)->mapWithKeys(fn (int $s, string $k) => [rtrim($k, '|') => $s])->intersectByKeys($tenants)->all();
    }

    /**
     * How much of the money written on a general page can be set against the account of this tenancy: all of it when it
     * is the person's only one (the rest stands as paid ahead), else what this unit owes. Batch 51.
     */
    public static function placeable(Business $business, RentTenancy $tenancy): int
    {
        $there = max(0, -(self::loose($business)[(string) $tenancy->party_id] ?? 0));
        $due = max(0, RentBooks::due($tenancy));

        if ($there === 0 || $due === 0) {
            return 0;
        }

        return Tenancies::query($business)->where('party_id', $tenancy->party_id)->distinct()->count('unit_id') === 1 ? $there : min($there, $due);
    }

    /** Kind words to copy, without a word of blame. */
    public static function text(Business $business, object $row): string
    {
        $months = collect($row->open)->map(fn (array $o) => \App\Modules\MessMoney\Support\Months::label($o['month']))->unique()->implode(', ');

        return (string) __('rent_dues.text', ['name' => (string) $row->tenancy->party?->name, 'unit' => $row->tenancy->unit->fullLabel(), 'months' => $months === '' ? (string) __('rent_bills.for.before') : $months, 'sum' => SheetList::sum($row->due), 'business' => $business->name]);
    }

    /** Taken from tenants in a time, by voucher type. @return Collection<int, Voucher> */
    public static function taken(Business $business, string $from, string $until): Collection
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'rent_take')->where('status', Voucher::POSTED)->whereBetween('voucher_date', [$from, $until])->with(['party', 'lines.account'])->orderByDesc('voucher_date')->orderByDesc('created_at')->get();
    }
}
