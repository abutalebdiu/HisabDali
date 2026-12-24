<?php

namespace App\Modules\YearClose\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\YearClose\Models\YearClose;
use App\Support\Display;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M13.20 Entries that came late: written on a day of a year, posted on the
 * first open day because the books of that day were closed (phones that were
 * offline, and entries cancelled after the year was closed). The owner marks
 * each as seen, or opens the year again. Added by hand (batch 21).
 *
 * The day written is ledger_entries.written_on; for entries from before that
 * column it is the day of the entry reversed, or of the voucher.
 */
final class LateEntries
{
    private const WRITTEN = 'COALESCE(e.written_on, o.entry_date, v.voucher_date)';

    /** @param array{starts_on: string, ends_on: string} $year */
    public static function page(string $businessId, array $year): LengthAwarePaginator
    {
        return self::query($businessId, $year['starts_on'], $year['ends_on'])
            ->leftJoin('users as u', 'u.id', '=', 'e.posted_by')->leftJoin('users as su', 'su.id', '=', 's.seen_by')
            ->orderByRaw('CASE WHEN s.id IS NULL THEN 0 ELSE 1 END')->orderByDesc('e.posted_at')->orderBy('e.id')
            ->select(['e.id', 'e.entry_date', 'e.entry_kind', 'e.posted_at', 'e.description', 'e.total', 'e.voucher_id', 'v.number', 'v.voucher_type', 'v.origin', 's.seen_at', 'u.name as by_name', 'su.name as seen_name'])
            ->selectRaw(self::WRITTEN.' AS written')
            ->paginate((int) YearCloseSettings::get('late_per_page'), ['*'], 'late')->withQueryString()->fragment('late')
            ->through(function ($r) {
                $r->label = $r->voucher_type ? Vouchers::label((string) $r->voucher_type) : null;

                return $r;
            });
    }

    /** All of them as rows for a file (the export for an audit, M51.05), the oldest first. Batch 32. @param array{starts_on: string, ends_on: string} $year */
    public static function rows(string $businessId, array $year): Collection
    {
        return self::query($businessId, $year['starts_on'], $year['ends_on'])->leftJoin('users as u', 'u.id', '=', 'e.posted_by')->orderBy('e.posted_at')->orderBy('e.id')
            ->select(['e.entry_date', 'e.entry_kind', 'e.posted_at', 'e.total', 'v.number', 'v.voucher_type', 's.seen_at', 'u.name as by_name'])->selectRaw(self::WRITTEN.' AS written')->get();
    }

    /** @param array{starts_on: string, ends_on: string} $year @return array{all: int, unseen: int} */
    public static function counts(string $businessId, array $year): array
    {
        $r = self::query($businessId, $year['starts_on'], $year['ends_on'])->selectRaw('COUNT(*) AS n, COUNT(*) FILTER (WHERE s.id IS NULL) AS unseen')->first();

        return ['all' => (int) $r->n, 'unseen' => (int) $r->unseen];
    }

    /**
     * Mark one entry, or all of the year, as looked at.
     *
     * @param  array{starts_on: string, ends_on: string}  $year
     * @return int how many were marked
     */
    public static function see(string $businessId, array $year, ?string $entryId, ?string $userId): int
    {
        $ids = self::query($businessId, $year['starts_on'], $year['ends_on'])->whereNull('s.id')->when($entryId, fn ($q) => $q->where('e.id', $entryId))->pluck('e.id');
        $done = 0;

        foreach ($ids->chunk(500) as $chunk) {
            $done += DB::table('year_late_seen')->insertOrIgnore($chunk->map(fn ($id) => [
                'id' => (string) Str::uuid7(), 'business_id' => $businessId, 'entry_id' => (string) $id, 'seen_by' => $userId, 'seen_at' => now(),
            ])->all());
        }

        return $done;
    }

    /**
     * The daily job: one notice a day for a business with entries that came
     * late into a closed year since the last notice and that nobody looked at.
     *
     * @return int businesses told
     */
    public static function run(): int
    {
        $told = 0;

        YearClose::query()->withoutGlobalScope('business')->where('state', YearClose::CLOSED)->orderByDesc('ends_on')->get()->groupBy('business_id')->each(function ($closes, $businessId) use (&$told) {
            try {
                $told += self::tell((string) $businessId, $closes->all()) ? 1 : 0;
            } catch (Throwable $e) {
                Log::warning('year_close.late notice failed', ['business_id' => (string) $businessId, 'error' => $e->getMessage()]);
            }
        });

        return $told;
    }

    /** @param list<YearClose> $closes newest first */
    private static function tell(string $businessId, array $closes): bool
    {
        $news = 0;
        $of = null;

        foreach ($closes as $close) {
            $since = $close->late_told_at ?? $close->closed_at;
            $n = self::query($businessId, $close->starts_on->toDateString(), $close->ends_on->toDateString())->whereNull('s.id')->where('e.posted_at', '>', $since)->count();

            if ($n > 0) {
                $news += $n;
                $of ??= $close;
            }
        }

        $business = $of === null ? null : Business::query()->find($businessId);

        if ($business === null || $business->status !== 'active') {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = (string) __('year_close.notice.'.$part, ['count' => Display::number($news), 'year' => Display::digits($of->name)], $locale);
            }
        }

        app()->setLocale($now);

        return DB::transaction(function () use ($business, $closes, $texts, $of) {
            foreach ($closes as $close) {
                $close->forceFill(['late_told_at' => now()])->save();
            }

            Notify::send($business, null, 'year_close.late', $texts + ['_dedupe' => $business->getKey().':'.YearBooks::today()],
                route('panel.year_close.show', $of->starts_on->toDateString(), absolute: false).'#late');

            return true;
        });
    }

    /** Late entries written on a day between the two; e entry, v voucher, o what it reverses, s who saw it. */
    private static function query(string $businessId, string $from, string $to): Builder
    {
        return DB::table('ledger_entries as e')
            ->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->leftJoin('ledger_entries as o', 'o.id', '=', 'e.reverses_entry_id')
            ->leftJoin('year_late_seen as s', 's.entry_id', '=', 'e.id')
            ->where('e.business_id', $businessId)->where('e.posted_late', true)->where('e.source_type', '<>', YearClose::SOURCE)
            // Cancelled since: it is out of the books again.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->whereRaw(self::WRITTEN.' BETWEEN ? AND ?', [$from, $to]);
    }
}
