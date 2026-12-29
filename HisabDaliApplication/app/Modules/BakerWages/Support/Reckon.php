<?php

namespace App\Modules\BakerWages\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakerWages\Models\BakerWageLine;
use App\Modules\BakerWages\Models\BakerWageRate;
use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.05 "হিসাব করুন": the only writer of baker_wage_runs and _lines. For one
 * maker or all, up to a day: the batches with the rate of the day they were
 * made, a day's wage once for a day with a batch of his, more or less by hand
 * with a word, and one voucher for each maker (baker_wage: Dr 5140 / Cr
 * 2020). What was reckoned is never reckoned again (lock, form key, unique
 * index); undone, its batches are free. A batch without a rate waits until
 * there is one. Added by hand (batch 40).
 */
final class Reckon
{
    /**
     * What a reckoning up to this day would be.
     *
     * @return array{people: array<string, array{party: Party, lines: list<array<string, mixed>>, sum: int, batches: int, unrated: int, hr: bool, owed: int}>, unrated: array<string, array{item: ?Item, n: int}>}
     */
    public static function plan(Business $business, string $to, ?string $partyId = null): array
    {
        $table = Rates::table($business);
        $due = Work::due($business, $to, $partyId)->whereNotNull('party_id');
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $due->pluck('item_id')->unique())->with('baseUnit')->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $ids = $due->pluck('party_id')->push($partyId)->filter()->unique()->values();
        $hr = Makers::paidInHr($business, $ids->all());
        $owed = WageBook::owed((string) $business->getKey(), $ids->all());
        $days = Work::paidDays($business, $ids->all());
        $out = ['people' => [], 'unrated' => []];

        foreach (Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $ids)->orderBy('name')->get() as $party) {
            $id = (string) $party->getKey();
            $out['people'][$id] = ['party' => $party, 'lines' => [], 'sum' => 0, 'batches' => 0, 'unrated' => 0, 'hr' => in_array($id, $hr, true), 'owed' => $owed[$id] ?? 0];
        }

        foreach ($due as $b) {
            if (! isset($out['people'][$b->party_id])) {
                continue;
            }

            $row = &$out['people'][$b->party_id];
            $rate = Rates::find($table, $b->item_id, $b->party_id, $b->day);
            $line = ['kind' => BakerWageLine::BATCH, 'batch_id' => $b->batch_id, 'item_id' => $b->item_id, 'item' => $items[$b->item_id] ?? null, 'qty' => $b->qty, 'share' => (int) $b->share, 'shares' => (int) $b->shares, 'done_on' => $b->day, 'rate_id' => $rate === null ? null : (string) $rate->getKey(), 'basis' => $rate?->basis,
                'paisa' => $rate === null ? null : Rates::worth($rate, (string) $b->qty, (int) $b->share, (int) $b->upto, (int) $b->shares)];
            $row['lines'][] = $line;
            $row['batches']++;
            $row['sum'] += (int) $line['paisa'];

            if ($rate === null) {
                $row['unrated']++;
                $row['hr'] || $out['unrated'][$b->item_id] = ['item' => $line['item'], 'n' => ($out['unrated'][$b->item_id]['n'] ?? 0) + 1];
            } elseif ($rate->basis === BakerWageRate::DAY && ! isset($days[$key = $b->party_id.'|'.$b->day])) {
                $days[$key] = true;
                $row['lines'][] = ['kind' => BakerWageLine::DAY, 'batch_id' => null, 'item_id' => null, 'item' => null, 'qty' => null, 'share' => null, 'shares' => null, 'done_on' => $b->day, 'rate_id' => (string) $rate->getKey(), 'basis' => $rate->basis, 'paisa' => $rate->rate_paisa];
                $row['sum'] += $rate->rate_paisa;
            }
            unset($row);
        }

        return $out;
    }

    /**
     * @param  array<string, array{seen: int, add: int, add_words: ?string, less: int, less_words: ?string}>  $rows  party id => what the page showed, in paisa
     * @return Collection<int, BakerWageRun>
     *
     * @throws WageException hr_off, nobody, person, in_hr, moved, words, nothing, below|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function save(Business $business, string $to, array $rows, string $key, string $userId): Collection
    {
        return WageBook::locked($business, function () use ($business, $to, $rows, $key, $userId) {
            $id = (string) $business->getKey();
            $have = BakerWageRun::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $key)->with('party')->get();

            if ($have->isNotEmpty()) {
                return $have; // the same form sent twice
            }

            Makers::needHr($business, 'rows');
            $rows === [] && throw new WageException('nobody', [], 'rows');
            $one = count($rows) === 1 ? (string) array_key_first($rows) : null;
            $plan = self::plan($business, $to, $one)['people'];
            $done = collect();

            // The staff and who made something here; a customer or a supplier sent by hand earns no wage.
            $known = Makers::all($business);

            foreach ($rows as $partyId => $row) {
                $known->has($partyId) || throw new WageException('person', [], 'rows');
                $mine = $plan[$partyId] ?? null;

                if ($mine === null) {
                    $party = $known[$partyId];
                    $mine = ['party' => $party, 'lines' => [], 'sum' => 0, 'hr' => Makers::paidInHr($business, [(string) $partyId]) !== []];
                }

                $name = $mine['party']->name;
                $mine['hr'] && throw new WageException('in_hr', ['name' => $name], 'rows.'.$partyId);
                $mine['sum'] === $row['seen'] || throw new WageException('moved', ['name' => $name], 'rows.'.$partyId);
                $done->push(self::keep($business, $mine['party'], $to, array_values(array_filter($mine['lines'], fn (array $l) => $l['paisa'] !== null)), $row, $key, $userId));
            }

            return $done;
        });
    }

    /** The reckoning was a mistake: its voucher goes, its batches are free again; money that was given stays with him as an advance. @throws WageException undone|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(BakerWageRun $run, string $reason, string $userId): void
    {
        WageBook::locked((string) $run->business_id, function () use ($run, $reason, $userId) {
            $row = BakerWageRun::query()->withoutGlobalScope('business')->lockForUpdate()->with(['voucher', 'party'])->findOrFail($run->getKey());
            $row->stands() || throw new WageException('undone', [], 'reason');
            // With a voucher WageKeeper does the rest, as it does from any other page.
            $row->voucher === null ? self::free($row) : Vouchers::reverse($row->voucher, $reason, $userId);
            Audit::record('commerce.bakery.wage.run_undone', $row, summary: __('baker_wages.audit.run_undone', ['who' => $row->auditLabel()], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }

    /** The owner deletes the account: words about the makers of the closed shops go; days and sums stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('baker_wage_lines')->whereIn('business_id', clone $closed)->where('kind', BakerWageLine::HAND)->update(['words' => '-']);
        DB::table('baker_wage_payments')->whereIn('business_id', clone $closed)->update(['note' => null]);
        DB::table('baker_wage_rates')->whereIn('business_id', clone $closed)->update(['note' => null]);
    }

    /** Its batches can be reckoned again. Called by undo() and WageKeeper. */
    public static function free(BakerWageRun $run): void
    {
        $run->forceFill(['undone_at' => now()])->save();
        BakerWageLine::query()->withoutGlobalScope('business')->where('run_id', $run->getKey())->update(['stands' => false, 'updated_at' => now()]);
    }

    /** @param list<array<string, mixed>> $lines @param array{add: int, add_words: ?string, less: int, less_words: ?string} $row */
    private static function keep(Business $business, Party $party, string $to, array $lines, array $row, string $key, string $userId): BakerWageRun
    {
        $id = (string) $party->getKey();
        $hand = [];

        foreach (['add' => 1, 'less' => -1] as $way => $sign) {
            if ($row[$way] > 0) {
                filled($row[$way.'_words']) || throw new WageException('words', ['name' => $party->name], 'rows.'.$id.'.'.$way.'_words');
                $hand[] = ['words' => mb_substr((string) $row[$way.'_words'], 0, 80), 'paisa' => $sign * $row[$way]];
            }
        }

        $lines === [] && $hand === [] && throw new WageException('nothing', ['name' => $party->name], 'rows.'.$id);
        [$work, $more] = [array_sum(array_column($lines, 'paisa')), array_sum(array_column($hand, 'paisa'))];
        $total = $work + $more;
        $total < 0 && throw new WageException('below', ['name' => $party->name], 'rows.'.$id);
        $voucher = $total === 0 ? null : Vouchers::create($business, 'baker_wage', ['voucher_date' => $to, 'party_id' => $id, 'meta' => ['baker_wage_to' => $to]], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, WageBook::COST)->getKey(), 'side' => 'debit', 'amount_paisa' => $total],
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, WageBook::OWED)->getKey(), 'side' => 'credit', 'amount_paisa' => $total],
        ], $userId);

        $run = new BakerWageRun;
        $run->forceFill([
            'business_id' => $business->getKey(), 'party_id' => $id, 'from_on' => $lines === [] ? $to : min(array_column($lines, 'done_on')), 'to_on' => $to, 'batches' => count(array_filter(array_column($lines, 'batch_id'))),
            'work_paisa' => $work, 'hand_paisa' => $more, 'total_paisa' => $total, 'voucher_id' => $voucher?->getKey(), 'form_key' => $key, 'created_by' => $userId,
        ])->save();
        $base = ['business_id' => (string) $business->getKey(), 'run_id' => (string) $run->getKey(), 'party_id' => $id, 'stands' => true, 'created_at' => now(), 'updated_at' => now()];
        $all = [
            ...array_map(fn (array $l) => ['id' => (string) Str::uuid(), 'words' => null, 'amount_paisa' => $l['paisa']] + array_intersect_key($l, array_flip(['kind', 'batch_id', 'item_id', 'rate_id', 'qty', 'share', 'shares', 'done_on'])) + $base, $lines),
            ...array_map(fn (array $h) => ['id' => (string) Str::uuid(), 'words' => $h['words'], 'amount_paisa' => $h['paisa'], 'kind' => BakerWageLine::HAND, 'batch_id' => null, 'item_id' => null, 'rate_id' => null, 'qty' => null, 'share' => null, 'shares' => null, 'done_on' => null] + $base, $hand),
        ];

        foreach (array_chunk($all, 200) as $some) {
            DB::table('baker_wage_lines')->insert($some);
        }

        // A batch that was taken back in this very moment (its row was waited for by the lines): look at it again.
        BakeBatch::query()->withoutGlobalScope('business')->whereIn('id', array_filter(array_column($lines, 'batch_id')))->where('state', '!=', BakeBatch::DONE)->exists() && throw new WageException('moved', ['name' => $party->name], 'rows.'.$id);
        $run->setRelation('party', $party)->setRelation('voucher', $voucher);
        Audit::record('commerce.bakery.wage.run_saved', $run, summary: __('baker_wages.audit.run_saved', ['who' => $run->auditLabel(), 'n' => Display::digits((string) $run->batches)], 'bn'), business: $business);

        return $run;
    }
}
