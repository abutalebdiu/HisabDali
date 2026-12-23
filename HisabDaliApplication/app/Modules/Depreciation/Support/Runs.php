<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Models\DepreciationLine;
use App\Modules\Depreciation\Models\DepreciationRun;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\YearClose\Support\FiscalYear;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M33.05 Posting the depreciation of a period: one voucher on its last day,
 * a line for each asset, oldest period first. An asset is in a period once.
 * The sum of an asset is what it should have lost by the last day (Wear)
 * less what stands on 1490 for it, so nothing is lost or counted twice when
 * the business changes from months to years. Nobody posts but a person.
 *
 * The only writer of asset_depreciation_runs and, with Disposals, of the
 * lines; DepreciationKeeper marks them when the voucher is reversed.
 * Added by hand (batch 25).
 */
final class Runs
{
    /**
     * What waits: every period that is over (up to $until, else today) with
     * something to write, oldest first.
     *
     * @return array{periods: list<array{kind: string, starts_on: string, ends_on: string, rows: list<array{book: AssetBook, from: string, amount: int, lost: int, cost: int}>, total: int}>,
     *               closed: list<array{book: AssetBook, ends_on: string}>, changed: list<AssetBook>}
     *         closed = its next period lies in a closed year; changed = the cost in the books is not the one the rule was made for
     */
    public static function waiting(Business $business, ?string $until = null, ?AssetBook $only = null): array
    {
        $until ??= DepreciationSettings::today();
        $books = self::books($business, $only);
        $ledger = BookLedger::of((string) $business->getKey(), $books->map(fn (AssetBook $b) => (string) $b->asset_id)->all());
        $lock = DepreciationSettings::lockDate($business);
        $periods = $closed = $changed = [];

        foreach ($books as $book) {
            $term = $book->term();
            ['cost' => $cost, 'lost' => $lost] = $ledger[(string) $book->asset_id];

            if ($cost !== $term->cost_paisa) {
                $changed[] = $book;

                continue;
            }

            if (! $term->wears()) {
                continue;
            }

            // $from is the first day not posted yet, $at the period looked at; one that is not worth a paisa goes with the next.
            $from = $at = DepreciationSettings::dayAfter(self::doneThrough($book));

            while ($lost < Wear::most($term) && ($period = DepreciationSettings::period($business, $at))['ends_on'] <= $until) {
                $at = DepreciationSettings::dayAfter($period['ends_on']);
                $amount = Wear::upTo($term, $period['ends_on'], $business) - $lost;

                if ($amount <= 0) {
                    continue;
                }

                if ($lock !== null && $period['ends_on'] <= $lock) {
                    $closed[] = ['book' => $book, 'ends_on' => $period['ends_on']];

                    break;
                }

                $periods[$period['ends_on']] ??= $period + ['rows' => [], 'total' => 0];
                $periods[$period['ends_on']]['rows'][] = ['book' => $book, 'from' => $from, 'amount' => $amount, 'lost' => $lost, 'cost' => $cost];
                $periods[$period['ends_on']]['total'] += $amount;
                $lost += $amount;
                $from = $at;
            }
        }

        ksort($periods);

        return ['periods' => array_values($periods), 'closed' => $closed, 'changed' => $changed];
    }

    /**
     * Posts the oldest period that waits. Many assets go in several vouchers.
     *
     * @param  int  $seen  the sum the page showed; when it is another by now, nothing is written
     *
     * @throws DepreciationException
     */
    public static function post(Business $business, string $endsOn, int $seen, string $formKey, ?string $userId): DepreciationRun
    {
        if (! Str::isUuid($formKey)) {
            throw new DepreciationException('form');
        }

        return DB::transaction(function () use ($business, $endsOn, $seen, $formKey, $userId) {
            $b = Books::lock($business);
            $id = (string) $b->getKey();
            $before = DepreciationRun::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', strtolower($formKey))->first();

            if ($before !== null) {
                return $before;
            }

            $period = self::waiting($b)['periods'][0] ?? null;

            if ($period === null || $period['ends_on'] > $endsOn) {
                throw new DepreciationException('nothing_waits', [], 'run');
            }
            if ($period['ends_on'] < $endsOn) {
                throw new DepreciationException('older_first', ['period' => self::label($period['kind'], $period['starts_on'], $period['ends_on'])], 'run');
            }

            $rows = array_slice($period['rows'], 0, (int) DepreciationSettings::get('assets_per_run'));
            $total = array_sum(array_column($rows, 'amount'));

            if ($total !== $seen) {
                throw new DepreciationException('changed_since', [], 'run');
            }

            $account = Books::byCode($b, DepreciationSettings::EXPENSE);
            Books::byCode($b, DepreciationSettings::ACCUMULATED);
            $label = self::label($period['kind'], $period['starts_on'], $period['ends_on'], 'bn');
            $voucher = Vouchers::create($b, 'depreciation', ['voucher_date' => $period['ends_on'], 'notes' => $label], array_map(fn (array $r) => ['line_kind' => 'account', 'account_id' => $account, 'side' => 'debit', 'amount_paisa' => $r['amount'],
                'asset_id' => (string) $r['book']->asset_id, 'description' => mb_substr($r['book']->asset->label(), 0, 200)], $rows), $userId);

            $run = new DepreciationRun;
            $run->forceFill(['business_id' => $id, 'period_kind' => $period['kind'], 'starts_on' => $period['starts_on'], 'ends_on' => $period['ends_on'], 'voucher_id' => $voucher->getKey(), 'total_paisa' => $total,
                'form_key' => strtolower($formKey), 'created_by' => $userId])->save();

            foreach ($rows as $r) {
                (new DepreciationLine)->forceFill(['business_id' => $id, 'run_id' => $run->getKey(), 'asset_book_id' => $r['book']->getKey(), 'asset_id' => $r['book']->asset_id, 'term_id' => $r['book']->term()->getKey(),
                    'from_on' => $r['from'], 'to_on' => $period['ends_on'], 'amount_paisa' => $r['amount']])->save();
            }

            return $run->setRelation('voucher', $voucher);
        });
    }

    /** Takes a whole period back; DepreciationKeeper says when that may be. */
    public static function undo(DepreciationRun $run, string $reason, ?string $userId): void
    {
        Vouchers::reverse(Voucher::withoutGlobalScope('business')->findOrFail($run->voucher_id), $reason, $userId);
    }

    /** The last day its depreciation is in the books for, or the day before the rule begins. */
    public static function doneThrough(AssetBook $book): string
    {
        $begins = DepreciationSettings::dayBefore($book->term()->effective_on->toDateString());
        $last = $book->relationLoaded('lines') ? $book->lines->max(fn (DepreciationLine $l) => $l->to_on->toDateString()) : $book->lines()->max('to_on');

        return $last === null ? $begins : max($begins, substr((string) $last, 0, 10));
    }

    /** "জুলাই ২০২৬" or "২০২৬-২৭ অর্থবছর"; a year of a business that has another first month by now says its days. */
    public static function label(string $kind, string $startsOn, string $endsOn, ?string $locale = null): string
    {
        if ($kind === DepreciationSettings::MONTH) {
            return Display::digits(CarbonImmutable::parse($startsOn)->locale($locale ?? app()->getLocale())->translatedFormat('F Y'));
        }

        return FiscalYear::end($startsOn) === $endsOn ? __('depreciation.year', ['year' => Display::digits(FiscalYear::name($startsOn))], $locale) : Display::date(CarbonImmutable::parse($startsOn)).' - '.Display::date(CarbonImmutable::parse($endsOn));
    }

    /** @return Collection<int, AssetBook> */
    private static function books(Business $business, ?AssetBook $only): Collection
    {
        return AssetBook::query()->withoutGlobalScope('business')->where('asset_books.business_id', $business->getKey())->where('asset_books.state', AssetBook::ACTIVE)
            ->when($only, fn ($q) => $q->whereKey($only->getKey()))->join('assets', 'assets.id', '=', 'asset_books.asset_id')->orderBy('assets.code')->select('asset_books.*')
            ->with(['asset', 'terms', 'lines'])->get();
    }
}
