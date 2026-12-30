<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M30.02 What every animal, batch and pond cost and brought in, always from
 * the ledger, in paisa. Lines that close a year never count.
 *
 *     UnitMoney::of($business, '2026-07-01', '2026-12-31')
 *     // 'b-<batch id>', 'u-<unit id>', '' => ['bought' => …, 'feed' => …, 'care' => …, 'other' => …, 'sold' => …, 'produce' => …, 'cost' => …, 'income' => …, 'left' => …]
 *
 * A line belongs to the batch whose operation it carries, else, when it
 * carries none, to the unit whose asset it carries. '' are lines on the
 * headings of animals and fish that name no unit. A crop cycle on a pond is
 * the crop's, not the pond's. Reads only. Added by hand (batch 25).
 */
final class UnitMoney
{
    public const COSTS = ['bought', 'feed', 'care', 'other'];

    public const INCOMES = ['sold', 'produce'];

    public const NONE = ['bought' => 0, 'feed' => 0, 'care' => 0, 'other' => 0, 'sold' => 0, 'produce' => 0, 'cost' => 0, 'income' => 0, 'left' => 0];

    /** Headings that are only for animals and fish. */
    private const OWN = [LivestockBooksSettings::BOUGHT, LivestockBooksSettings::FEED, LivestockBooksSettings::CARE, LivestockBooksSettings::SOLD, LivestockBooksSettings::PRODUCE];

    /** @return array<string, array<string, int>> only those with money */
    public static function of(Business $business, ?string $from, string $to): array
    {
        $rows = self::base($business, $from, $to)
            ->where(fn ($q) => $q->whereNotNull('b.id')->orWhereNotNull('u.id')->orWhereIn('a.code', self::OWN))
            ->groupByRaw('1, 2, 3')
            ->selectRaw(self::key().' as unit_key, a.code, a.account_type, sum(ll.debit) - sum(ll.credit) as net')->get();
        $out = [];

        foreach ($rows as $row) {
            $key = (string) $row->unit_key;
            $income = $row->account_type === 'income';
            $paisa = $income ? -(int) $row->net : (int) $row->net;
            $out[$key] ??= self::NONE;
            $out[$key][self::kind((string) $row->code, $income)] += $paisa;
            $out[$key][$income ? 'income' : 'cost'] += $paisa;
            $out[$key]['left'] += $income ? $paisa : -$paisa;
        }

        return array_filter($out, fn (array $r) => $r !== self::NONE);
    }

    /** @param iterable<array<string, int>> $rows @return array<string, int> */
    public static function sum(iterable $rows): array
    {
        $sum = self::NONE;

        foreach ($rows as $row) {
            foreach ($sum as $key => $_) {
                $sum[$key] += $row[$key] ?? 0;
            }
        }

        return $sum;
    }

    /**
     * Every line of the books of one animal or batch, the latest first; of a
     * group or pond those that belong to no batch.
     *
     * @return Collection<int, object{day: string, kind: string, code: string, heading: string, said: ?string, number: ?string, voucher_id: ?string, voucher_type: ?string, paisa: int, income: bool}>
     */
    public static function lines(Business $business, LivestockUnit $unit, ?LivestockBatch $batch, ?string $from, string $to, int $most): Collection
    {
        $name = app()->getLocale() === 'en' ? 'coalesce(a.name_en, a.name_bn)' : 'a.name_bn';

        return self::base($business, $from, $to)->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->when($batch !== null, fn ($q) => $q->where('b.id', $batch->getKey()), fn ($q) => $q->where('u.id', $unit->getKey())->whereNull('b.id'))
            ->orderByDesc('ll.entry_date')->orderByDesc('ll.id')->limit($most)
            ->selectRaw("ll.entry_date as day, a.code, a.account_type, {$name} as heading, v.id as voucher_id, v.number, v.voucher_type, v.notes, ll.debit, ll.credit")->get()
            ->map(function (object $r) {
                $income = $r->account_type === 'income';

                return (object) [
                    'day' => substr((string) $r->day, 0, 10), 'kind' => self::kind((string) $r->code, $income), 'code' => (string) $r->code, 'heading' => (string) $r->heading, 'said' => $r->notes, 'number' => $r->number, 'voucher_id' => $r->voucher_id,
                    'voucher_type' => $r->voucher_type, 'paisa' => $income ? (int) $r->credit - (int) $r->debit : (int) $r->debit - (int) $r->credit, 'income' => $income,
                ];
            });
    }

    /** The first day with money of any of them, or null. */
    public static function firstOfAll(Business $business): ?string
    {
        $day = self::base($business, null, LivestockBooksSettings::today())->where(fn ($q) => $q->whereNotNull('b.id')->orWhereNotNull('u.id')->orWhereIn('a.code', self::OWN))->min('ll.entry_date');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    private static function kind(string $code, bool $income): string
    {
        return $income ? ($code === LivestockBooksSettings::SOLD ? 'sold' : 'produce') : match ($code) {
            LivestockBooksSettings::BOUGHT => 'bought',
            LivestockBooksSettings::FEED => 'feed',
            LivestockBooksSettings::CARE => 'care',
            default => 'other',
        };
    }

    private static function key(): string
    {
        return "case when b.id is not null then 'b-' || b.id::text when u.id is not null then 'u-' || u.id::text else '' end";
    }

    /** Income and expense lines with the batch or unit they belong to. */
    private static function base(Business $business, ?string $from, string $to): Builder
    {
        return DB::table('ledger_lines as ll')
            ->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->leftJoin('livestock_batches as b', 'b.operation_id', '=', 'll.operation_id')
            ->leftJoin('livestock_units as u', fn ($j) => $j->on('u.asset_id', '=', 'll.asset_id')->whereNull('ll.operation_id'))
            ->where('ll.business_id', $business->getKey())
            ->when($from !== null, fn ($q) => $q->where('ll.entry_date', '>=', $from))->where('ll.entry_date', '<=', $to)
            ->whereIn('a.account_type', ['income', 'expense'])
            // Batch 47 (M85.05): a round of a hatchery is neither an animal nor a pond, and it does name whose money it is; its pages are Hatchery's.
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('operations as ho')->whereColumn('ho.id', 'll.operation_id')->where('ho.operation_type', Operation::HATCH_RUN))
            ->where('ll.is_closing', false);
    }
}
