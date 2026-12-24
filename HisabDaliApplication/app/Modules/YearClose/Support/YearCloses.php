<?php

namespace App\Modules\YearClose\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\CoopProfit\Support\ProfitShares;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\YearClose\Models\YearClose;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M13.20 The only writer of year_closes, of businesses.fiscal_start_month
 * and of businesses.lock_date. Added by hand (batch 21).
 *
 *  - close(): one entry dated the last day brings every income and expense
 *    account to zero against the owner's capital (3010), marked is_closing so
 *    that the reports of the year stay as they were; what the owner took out
 *    (3020) stays where it is. A year with entries but no income or expense is
 *    closed with a profit of 0 and without an entry. Then the books are locked up to the last day.
 *  - reopen(): the latest closed year only; the lock goes back first, then
 *    the entry is reversed on its own day. Closing again makes a new row and
 *    a new entry.
 *  - setStartMonth(): the first month of the year, while no year is closed.
 *
 * The business row is locked FOR UPDATE first; every posting holds it FOR
 * SHARE, so nothing is written into the year between the checks and the lock.
 */
final class YearCloses
{
    /**
     * @param  string  $startsOn  first day of the year
     * @param  list<string>  $seen  keys of the warnings that were ticked
     * @param  int|null  $profitSeen  the profit the page showed; when the books changed since, nothing is closed
     *
     * @throws YearCloseException
     */
    public static function close(Business $business, string $startsOn, array $seen, ?int $profitSeen, ?string $note, ?string $userId): YearClose
    {
        return DB::transaction(function () use ($business, $startsOn, $seen, $profitSeen, $note, $userId) {
            $b = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $id = (string) $b->getKey();
            $year = FiscalYear::of($startsOn, $b);

            if ($year['starts_on'] !== $startsOn) {
                throw new YearCloseException('no_year');
            }
            if (Years::closed($id, $startsOn)) {
                throw new YearCloseException('already', ['year' => Display::digits($year['name'])]);
            }
            if (YearClose::query()->withoutGlobalScope('business')->where('business_id', $id)->where('state', YearClose::CLOSED)->where('ends_on', '>=', $year['starts_on'])->exists()) {
                // Closed under another first month, or a later year that is closed: this one lies inside.
                throw new YearCloseException('inside');
            }

            $balances = YearBooks::balances($id, $year['ends_on']);
            $checks = YearChecks::run($b, $year, $balances);

            if (! $checks['ready']) {
                throw new YearCloseException('not_ready');
            }
            if ($balances->isEmpty() || ! YearBooks::used($id, $year['starts_on'], $year['ends_on'])) {
                throw new YearCloseException('nothing');
            }
            if (array_diff(array_keys($checks['look']), $seen) !== []) {
                throw new YearCloseException('look_first', [], 'seen');
            }

            $result = YearBooks::result($balances);

            if ($profitSeen !== null && $profitSeen !== $result['profit']) {
                throw new YearCloseException('changed');
            }

            $lock = self::day($b->getAttribute('lock_date'));
            $row = new YearClose;
            $row->forceFill([
                'business_id' => $id, 'name' => $year['name'], 'starts_on' => $year['starts_on'], 'ends_on' => $year['ends_on'], 'state' => YearClose::CLOSED,
                'income_paisa' => $result['income'], 'expense_paisa' => $result['expense'], 'profit_paisa' => $result['profit'],
                'lock_before' => $lock, 'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'checks' => ['looked' => array_map(fn (array $l) => $l['count'], $checks['look']), 'accounts' => count($result['lines'])],
                'closed_by' => $userId, 'closed_at' => now(),
            ])->save();

            if ($result['lines'] !== []) {
                if ($lock !== null && $lock >= $year['ends_on']) {
                    // Locked by hand before: opened for this one entry and closed again below.
                    $b->forceFill(['lock_date' => Years::lastClosedEnd($id, $year['ends_on'])])->saveQuietly();
                }

                $entry = self::post($b, $row, $result);
                $row->forceFill(['entry_id' => $entry->getKey()])->save();
            }

            $b->forceFill(['lock_date' => $lock !== null && $lock > $year['ends_on'] ? $lock : $year['ends_on']])->save();

            Audit::record('core.ledger.year.closed', $row,
                summary: __('year_close.audit.closed', ['year' => $row->name, 'profit' => Money::signed($row->profit_paisa)], 'bn'),
                meta: ['ends_on' => $year['ends_on'], 'profit_paisa' => $row->profit_paisa, 'entry_id' => $row->entry_id, 'looked' => array_keys($checks['look'])], business: $b);

            return $row;
        });
    }

    /**
     * Open the latest closed year again.
     *
     * @throws YearCloseException
     */
    public static function reopen(Business $business, YearClose $close, string $reason, ?string $userId): YearClose
    {
        $reason = trim($reason);
        [$min, $max] = YearCloseSettings::pair('reason');

        if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
            throw new YearCloseException('reason', ['min' => Display::number($min), 'max' => Display::number($max)], 'reason');
        }

        return DB::transaction(function () use ($business, $close, $reason, $userId) {
            $b = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $id = (string) $b->getKey();
            $row = YearClose::query()->withoutGlobalScope('business')->where('business_id', $id)->whereKey($close->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->isClosed()) {
                throw new YearCloseException('not_closed');
            }

            $end = $row->ends_on->toDateString();
            $later = YearClose::query()->withoutGlobalScope('business')->where('business_id', $id)->where('state', YearClose::CLOSED)->where('ends_on', '>', $end)->orderByDesc('ends_on')->value('name');

            if ($later !== null) {
                throw new YearCloseException('later_first', ['year' => Display::digits((string) $later)]);
            }

            // Batch 31 (M49.05): an association has shared the profit of this year; that is taken back first.
            if (ProfitShares::standing($row)) {
                throw new YearCloseException('shared', ['year' => Display::digits($row->name)]);
            }

            $row->forceFill(['state' => YearClose::REOPENED, 'reopened_by' => $userId, 'reopened_at' => now(), 'reopen_reason' => $reason])->save();

            // The lock goes back to where it stood, but never into a year that stays closed; then the entry can go on its own day.
            $before = self::day($row->lock_before);
            $lock = max((string) ($before !== null && $before < $end ? $before : ''), (string) Years::lastClosedEnd($id)) ?: null;
            $b->forceFill(['lock_date' => $lock])->save();

            if ($row->entry_id !== null) {
                $row->forceFill(['reversal_entry_id' => Posting::reverse((string) $row->entry_id, $reason, userId: $userId)->getKey()])->save();
            }

            Audit::record('core.ledger.year.reopened', $row, summary: __('year_close.audit.reopened', ['year' => $row->name, 'reason' => $reason], 'bn'),
                meta: ['reason' => $reason, 'ends_on' => $end, 'reversal_entry_id' => $row->reversal_entry_id, 'lock_date' => $lock], business: $b);

            return $row;
        });
    }

    /** @throws YearCloseException while a year is closed */
    public static function setStartMonth(Business $business, int $month): void
    {
        DB::transaction(function () use ($business, $month) {
            $b = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            if (YearClose::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', YearClose::CLOSED)->exists()) {
                throw new YearCloseException('month_fixed', [], 'month');
            }

            $old = FiscalYear::month($b);

            if ($old === $month) {
                return;
            }

            $b->forceFill(['fiscal_start_month' => $month])->save();
            Audit::record('core.ledger.year.month_changed', $b, summary: __('year_close.audit.month', ['month' => __('year_close.months.'.$month, [], 'bn')], 'bn'),
                changes: ['fiscal_start_month' => [$old, $month]], business: $b);
        });
    }

    /**
     * Whoever changes a business's lock date later on (a settings page, a
     * script): it may not lie before the end of a closed year. Only reopen()
     * takes it back, and there the year is no longer closed. Registered in
     * AppServiceProvider.
     */
    public static function watch(): void
    {
        Business::updating(function (Business $b) {
            if (! $b->isDirty('lock_date') || ($end = Years::lastClosedEnd((string) $b->getKey())) === null) {
                return;
            }

            if ((string) self::day($b->getAttribute('lock_date')) < $end) {
                throw new YearCloseException('lock', ['date' => Display::date(CarbonImmutable::parse($end))], 'lock_date');
            }
        });
    }

    // ------------------------------------------------------------------ inside

    /** @param array{lines: list<object>, profit: int} $result */
    private static function post(Business $business, YearClose $row, array $result): JournalEntry
    {
        $capital = (string) YearCloseSettings::get('capital_account');
        DB::table('accounts')->where('business_id', $business->getKey())->where('code', $capital)->exists() || BusinessBooks::setUp($business);
        $lines = [];

        foreach ($result['lines'] as $a) {
            $lines[] = ['account' => $a->id, $a->net > 0 ? 'credit' : 'debit' => abs($a->net)];
        }

        if ($result['profit'] !== 0) {
            $lines[] = ['account' => $capital, $result['profit'] > 0 ? 'credit' : 'debit' => abs($result['profit'])];
        }

        return Posting::post(
            business: $business,
            date: $row->ends_on->toDateString(),
            lines: $lines,
            source: ['type' => YearClose::SOURCE, 'id' => (string) $row->getKey()],
            memo: (string) __('year_close.memo', ['year' => Display::digits($row->name)], 'bn'),
            rule: 'year_close.v1',
            userId: $row->closed_by,
            closing: true,
        ) ?? throw new YearCloseException('failed');
    }

    private static function day(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : CarbonImmutable::parse($value)->toDateString();
    }
}
