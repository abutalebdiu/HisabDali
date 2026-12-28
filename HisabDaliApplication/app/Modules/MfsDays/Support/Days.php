<?php

namespace App\Modules\MfsDays\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Cashbook\Models\CashCount;
use App\Modules\Cashbook\Support\BookChanged;
use App\Modules\Cashbook\Support\CashCounts;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\MfsDays\Models\MfsDay;
use App\Modules\MfsDays\Models\MfsDayLine;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\FloatBook;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\MfsFloats\Support\MfsSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M65.02 The days of an agent: matched, and opened again. The only writer of
 * mfs_days and mfs_day_lines. What should be there is read from the ledger; a
 * difference is written only when he ticks it, by the common count of cash
 * (CashCounts, 5920), and only for today: a count is one of what is there
 * now. Added by hand (batch 39).
 */
final class Days
{
    /** Whether this day, or one after it, stands matched: then nothing new is written on it. */
    public static function closedFrom(Business|string $business, string $day): bool
    {
        return MfsDay::query()->withoutGlobalScope('business')->where('business_id', $business instanceof Business ? $business->getKey() : $business)->closed()->where('day', '>=', $day)->exists();
    }

    /** The matched day, if it stands. */
    public static function closed(Business $business, string $day): ?MfsDay
    {
        return MfsDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->closed()->where('day', $day)->first();
    }

    /** A day that can be looked at and matched: today or some days back. */
    public static function can(string $day): bool
    {
        $today = LedgerReport::today();

        return $day <= $today && $day >= Carbon::parse($today)->subDays((int) MfsSettings::get('back_days'))->toDateString();
    }

    /**
     * What he found beside what should be there; writes nothing.
     *
     * @param  array<string, int>  $found  id of the row (float id or "drawer") => paisa
     * @return list<array<string, mixed>> rows of FloatBook::day with found and difference
     */
    public static function compare(Business $business, string $day, array $found): array
    {
        return array_map(function (array $row) use ($found) {
            isset($found[$row['id']]) || throw new MfsException('found', ['name' => $row['name']], 'found.'.$row['id'], 'mfs_days');

            return $row + ['found' => $found[$row['id']], 'difference' => $found[$row['id']] - $row['balance']];
        }, FloatBook::day($business, $day));
    }

    /**
     * Close the day.
     *
     * @param  array<string, int>  $found  id => paisa
     * @param  array<string, int>  $seen  id => what should be there when he looked
     * @param  list<string>  $write  ids whose difference is written
     * @param  list<array{note: int, count: int}>  $breakdown  the notes in the drawer
     *
     * @throws MfsException day, closed, moved, found, only_today|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function close(Business $business, string $day, array $found, array $seen, array $write, array $breakdown, ?string $note, string $key, ?string $userId): MfsDay
    {
        self::can($day) || throw new MfsException('day', field: 'day', file: 'mfs_days');

        return DB::transaction(function () use ($business, $day, $found, $seen, $write, $breakdown, $note, $key, $userId) {
            Drawer::of($business, lock: true);

            if ($same = MfsDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first()) {
                return $same;
            }
            self::closed($business, $day) === null || throw new MfsException('closed', ['day' => Display::date(Carbon::parse($day))], 'day', 'mfs_days');

            $rows = self::compare($business, $day, $found);
            $today = $day === LedgerReport::today();
            $write === [] || $today || throw new MfsException('only_today', field: 'write', file: 'mfs_days');

            foreach ($rows as $row) {
                ($seen[$row['id']] ?? null) === $row['balance'] || throw new MfsException('moved', [], 'day', 'mfs_days');
            }

            $matched = new MfsDay;
            $matched->forceFill([
                'business_id' => $business->getKey(), 'day' => $day, 'state' => MfsDay::CLOSED, 'difference_paisa' => array_sum(array_column($rows, 'difference')), 'note' => $note === '' ? null : $note,
                'closed_at' => now(), 'created_by' => $userId, 'form_key' => $key,
            ])->save();

            foreach ($rows as $row) {
                $drawer = $row['kind'] === 'drawer';
                $count = $today && ($drawer || $row['difference'] !== 0) ? self::count($business, $row, in_array($row['id'], $write, true), $drawer ? $breakdown : [], $day, $userId) : null;
                $line = new MfsDayLine;
                $line->forceFill([
                    'business_id' => $business->getKey(), 'mfs_day_id' => $matched->getKey(), 'float_id' => $row['float']?->getKey(), 'account_id' => $row['account_id'],
                    'should_paisa' => $row['balance'], 'found_paisa' => $row['found'], 'difference_paisa' => $row['difference'], 'cash_count_id' => $count?->getKey(),
                ])->save();
            }

            Audit::record('commerce.mfs_agent.day.closed', $matched, summary: __('mfs_days.audit.closed', ['day' => Display::date($matched->day)], 'bn'), business: $business);

            return $matched;
        });
    }

    /** The common count of one account, with its voucher when he ticked it. */
    private static function count(Business $business, array $row, bool $post, array $breakdown, string $day, ?string $userId): CashCount
    {
        try {
            return CashCounts::save($business, Account::withoutGlobalScope('business')->findOrFail($row['account_id']), $row['found'], $row['balance'], $breakdown, $post, __('mfs_days.count_reason', ['day' => Display::date(Carbon::parse($day))]), $userId);
        } catch (BookChanged) {
            throw new MfsException('moved', [], 'day', 'mfs_days');
        }
    }

    /**
     * Open it again with a word: what the count wrote is taken back. Only the
     * last matched one, so that no matched day changes behind his back.
     *
     * @throws MfsException later|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function reopen(MfsDay $matched, string $word, ?string $userId): MfsDay
    {
        return DB::transaction(function () use ($matched, $word, $userId) {
            Drawer::of((string) $matched->business_id, lock: true);
            $matched = MfsDay::query()->withoutGlobalScope('business')->whereKey($matched->getKey())->with('lines.cashCount.voucher')->lockForUpdate()->firstOrFail();

            if (! $matched->isClosed()) {
                return $matched;
            }

            $later = MfsDay::query()->withoutGlobalScope('business')->where('business_id', $matched->business_id)->closed()->where('day', '>', $matched->day->toDateString())->orderByDesc('day')->first();
            $later === null || throw new MfsException('later', ['day' => Display::date($later->day)], 'word', 'mfs_days');

            foreach ($matched->lines as $line) {
                if ($line->isWritten()) {
                    CashCounts::reverse($line->cashCount, __('mfs_days.open_reason', ['day' => Display::date($matched->day), 'word' => $word]), $userId);
                }
            }

            $matched->forceFill(['state' => MfsDay::OPENED, 'opened_at' => now(), 'opened_by' => $userId, 'opened_word' => $word])->save();
            Audit::record('commerce.mfs_agent.day.opened', $matched, summary: __('mfs_days.audit.opened', ['day' => Display::date($matched->day)], 'bn'));

            return $matched;
        });
    }

    /** Words on matched days of businesses this owner had; the figures stay. */
    public static function forget(string $userId): void
    {
        DB::table('mfs_days')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['note' => null, 'opened_word' => null]);
    }

    /** Ids of the rows that moved since the day was matched. @return list<string> account ids */
    public static function movedSince(MfsDay $matched): array
    {
        $matched->loadMissing('lines.cashCount.voucher');
        $now = FloatBook::balances((string) $matched->business_id, $matched->lines->pluck('account_id')->map(strval(...))->all(), $matched->day->toDateString());

        return $matched->isClosed() ? $matched->lines->filter(fn (MfsDayLine $l) => $now[(string) $l->account_id] !== ($l->isWritten() ? $l->found_paisa : $l->should_paisa))->pluck('account_id')->map(strval(...))->values()->all() : [];
    }

    /** What was written as short and as over, of these days, and what the last of them left open. @param iterable<MfsDay> $days with lines.cashCount.voucher @return array{short: int, over: int, open: int} */
    public static function sums(iterable $days): array
    {
        $sums = ['short' => 0, 'over' => 0, 'open' => 0];
        $closed = collect($days)->filter(fn (MfsDay $d) => $d->isClosed())->sortBy('day');

        foreach ($closed->flatMap->lines as $line) {
            if ($line->isWritten()) {
                $sums[$line->difference_paisa < 0 ? 'short' : 'over'] += abs($line->difference_paisa);
            }
        }

        $sums['open'] = (int) $closed->last()?->lines->reject(fn (MfsDayLine $l) => $l->isWritten())->sum('difference_paisa');

        return $sums;
    }
}
