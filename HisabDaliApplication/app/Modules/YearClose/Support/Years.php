<?php

namespace App\Modules\YearClose\Support;

use App\Models\Business;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\YearClose\Models\YearClose;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/** M13.20 The years of a business: from the first entry in its books up to today. Reads only. Added by hand (batch 21). */
final class Years
{
    /** The closing that counts for the year that begins on the day, or null. */
    public static function closed(string $businessId, string $startsOn): ?YearClose
    {
        return YearClose::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('starts_on', $startsOn)->where('state', YearClose::CLOSED)->first();
    }

    /** Last day of the latest closed year (that ends before $before, when given), or null. */
    public static function lastClosedEnd(string $businessId, ?string $before = null): ?string
    {
        $end = YearClose::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('state', YearClose::CLOSED)
            ->when($before, fn ($q) => $q->where('ends_on', '<', $before))->max('ends_on');

        return $end ? substr((string) $end, 0, 10) : null;
    }

    /** First day of the oldest year there is something in, or of this year. */
    public static function firstStart(Business $business): string
    {
        $today = YearBooks::today();

        return FiscalYear::start(min(YearBooks::firstDay((string) $business->getKey()) ?? $today, $today), $business);
    }

    /** The year that begins on the day when it is one of this business and has begun, or null. @return array{name: string, starts_on: string, ends_on: string}|null */
    public static function find(Business $business, string $startsOn): ?array
    {
        if (! preg_match('/^\d{4}-\d{2}-01$/', $startsOn) || ! checkdate((int) substr($startsOn, 5, 2), 1, (int) substr($startsOn, 0, 4))) {
            return null;
        }

        $year = FiscalYear::of($startsOn, $business);

        return $year['starts_on'] === $startsOn && $startsOn <= YearBooks::today() && $startsOn >= self::firstStart($business) ? $year : null;
    }

    /**
     * Newest first. state: running (not over), open (over, not closed, an
     * earlier one goes first), next (over, can be closed now), empty (over,
     * nothing to close), closed. A year with entries but no income or expense
     * is closed like any other, with a profit of 0; it does not hold up the
     * year after it (batch 26).
     *
     * @return Collection<int, array{name: string, starts_on: string, ends_on: string, state: string, close: ?YearClose, profit: ?int}>
     */
    public static function list(Business $business): Collection
    {
        $id = (string) $business->getKey();
        $today = YearBooks::today();
        $first = self::firstStart($business);
        $closed = YearClose::query()->withoutGlobalScope('business')->where('business_id', $id)->where('state', YearClose::CLOSED)->with('closer:id,name')->get()->keyBy(fn (YearClose $c) => $c->starts_on->toDateString());
        $lastEnd = self::lastClosedEnd($id);
        $out = collect();

        for ($start = FiscalYear::start($today, $business); $start >= $first && $out->count() < (int) YearCloseSettings::get('years_shown'); $start = CarbonImmutable::parse($start)->subYearNoOverflow()->toDateString()) {
            $year = ['name' => FiscalYear::name($start), 'starts_on' => $start, 'ends_on' => FiscalYear::end($start)];
            $close = $closed->get($start);
            $totals = $close ? null : ProfitService::totals($id, $start, min($year['ends_on'], $today));
            $state = match (true) {
                $close !== null => YearClose::CLOSED,
                $year['ends_on'] >= $today => 'running',
                self::nothing($id, $year, $lastEnd) => 'empty',
                default => 'open',
            };
            $out->push($year + ['state' => $state, 'close' => $close, 'profit' => $close ? $close->profit_paisa : $totals['profit'], 'income' => $totals['income'] ?? 0, 'expense' => $totals['expense'] ?? 0]);
        }

        // The oldest goes first: one with income or expense that is not closed holds up all the later ones.
        $free = true;

        foreach ($out->where('state', 'open')->reverse() as $i => $y) {
            $moved = $y['income'] !== 0 || $y['expense'] !== 0;
            $out[$i] = $free ? ['state' => 'next'] + $y : $y;
            $free = $free && ! $moved;
        }

        return $out->map(fn (array $y) => Arr::except($y, ['income', 'expense']));
    }

    /**
     * Nothing to close: older than a closed year, or not one entry in the books.
     *
     * @param  array{starts_on: string, ends_on: string}  $year
     */
    public static function nothing(string $businessId, array $year, ?string $lastEnd): bool
    {
        return ($lastEnd !== null && $year['ends_on'] <= $lastEnd) || ! YearBooks::used($businessId, $year['starts_on'], $year['ends_on']);
    }
}
