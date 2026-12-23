<?php

namespace App\Modules\BookWarnings\Support;

use App\Models\Business;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Support\Finders\CashFinder;
use App\Modules\BookWarnings\Support\Finders\DepositFinder;
use App\Modules\BookWarnings\Support\Finders\ExpenseFinder;
use App\Modules\BookWarnings\Support\Finders\Finder;
use App\Modules\BookWarnings\Support\Finders\StockFinder;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * M36.06 The look at the books of a business. Rules and sums of the server
 * only: no AI service is asked and no credit is used.
 *
 *  - run(): in the night, every few minutes a piece, only businesses with
 *    something written since the last look, each once a night; then one
 *    notice (WarningNews). One that fails does not hold up the others.
 *  - now(): the button of the page, a few times an hour.
 *
 * Added by hand (batch 24).
 */
final class Looks
{
    /** @var array<string, class-string<Finder>> */
    private const FINDERS = ['expense' => ExpenseFinder::class, 'deposit' => DepositFinder::class, 'stock' => StockFinder::class, 'cash' => CashFinder::class];

    /** One piece of the night. @return array{looked: int, found: int, told: int, failed: int} */
    public static function run(): array
    {
        $done = ['looked' => 0, 'found' => 0, 'told' => 0, 'failed' => 0];
        $stop = hrtime(true) + (int) WarningSettings::get('job_seconds') * 1_000_000_000;

        foreach (self::waiting()->limit((int) WarningSettings::get('job_batch'))->get() as $business) {
            if (hrtime(true) > $stop) {
                break;
            }

            self::note((string) $business->getKey(), ['tried_at' => now()]);

            try {
                $done['found'] += self::at($business);
                $done['looked']++;
                $done['told'] += WarningNews::tell($business);
            } catch (Throwable $e) {
                report($e);
                $done['failed']++;
            }
        }

        // Once a night, when everybody was looked at.
        if ($done['looked'] === 0 && Cache::add('book-warnings:tidy:'.WarningSettings::today()->toDateString(), 1, 86400)) {
            Warnings::forgetOld();
        }

        return $done;
    }

    /** Businesses the night has not looked at, with anything written since the last look or not told yet. @return Builder<Business> */
    public static function waiting(): Builder
    {
        $night = WarningSettings::today()->utc();
        $since = fn (string $column) => $column." >= COALESCE(looks.looked_at, '-infinity'::timestamp)";

        return Business::query()->select('businesses.*')->leftJoin('book_warning_looks as looks', 'looks.business_id', '=', 'businesses.id')
            ->whereNotIn('businesses.status', ['suspended', 'closed'])->where(fn (Builder $q) => $q->whereNull('looks.tried_at')->orWhere('looks.tried_at', '<', $night))
            ->where(fn (Builder $q) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('ledger_entries as e')->whereColumn('e.business_id', 'businesses.id')->whereRaw($since('e.posted_at')))
                ->orWhereExists(fn ($c) => $c->selectRaw('1')->from('cash_counts as c')->whereColumn('c.business_id', 'businesses.id')->whereRaw($since('c.created_at')))
                // Found by the button of one person, and the others have not heard of it.
                ->orWhereExists(fn ($w) => $w->selectRaw('1')->from('book_warnings as w')->whereColumn('w.business_id', 'businesses.id')->where('w.state', BookWarning::FRESH)->whereNull('w.gone_at')->whereRaw("w.found_at > COALESCE(looks.told_at, '-infinity'::timestamp)")))
            ->orderByRaw('looks.tried_at NULLS FIRST')->orderBy('businesses.id');
    }

    /** The button. @return int new warnings @throws WarningException busy */
    public static function now(Business $business): int
    {
        $key = 'book-warnings:'.$business->getKey();

        if (RateLimiter::tooManyAttempts($key, (int) WarningSettings::get('looks_per_hour'))) {
            throw new WarningException('busy', ['minutes' => Display::number((int) ceil(RateLimiter::availableIn($key) / 60))]);
        }

        RateLimiter::hit($key, 3600);

        return self::at($business);
    }

    /** @return int new warnings */
    public static function at(Business $business): int
    {
        $id = (string) $business->getKey();

        return DB::transaction(function () use ($business, $id) {
            // The night and the button at once: one after the other.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['book-warnings.'.$id]);
            $began = CarbonImmutable::now('UTC');
            $last = DB::table('book_warning_looks')->where('business_id', $id)->value('looked_at');
            // An entry that was being written at the last look has an earlier moment than its commit.
            $since = $last === null ? $began->subDays((int) WarningSettings::get('first_days')) : CarbonImmutable::parse($last, 'UTC')->subMinutes((int) WarningSettings::get('overlap_minutes'));
            $numbers = WarningSettings::numbers($business);
            $kinds = [];
            $found = [];

            foreach (WarningSettings::topics($business) as $topic) {
                $kinds = [...$kinds, ...BookWarning::KINDS[$topic]];
                $found = [...$found, ...app(self::FINDERS[$topic])->find($business, $numbers, $since)];
            }

            $new = Warnings::put($business, $kinds, $found);
            self::note($id, ['looked_at' => $began]);

            return $new;
        });
    }

    public static function lastLook(string $businessId): ?CarbonImmutable
    {
        $at = DB::table('book_warning_looks')->where('business_id', $businessId)->value('looked_at');

        return $at === null ? null : CarbonImmutable::parse($at, 'UTC')->timezone('Asia/Dhaka');
    }

    /** @param array<string, mixed> $values */
    public static function note(string $businessId, array $values): void
    {
        DB::table('book_warning_looks')->upsert([$values + ['business_id' => $businessId, 'created_at' => now(), 'updated_at' => now()]], ['business_id'], [...array_keys($values), 'updated_at']);
    }
}
