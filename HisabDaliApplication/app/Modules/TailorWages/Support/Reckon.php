<?php

namespace App\Modules\TailorWages\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorWages\Models\TailorWageLine;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M62.04 "হিসাব করুন": the only writer of tailor_wage_runs and _lines. For one
 * tailor or all, up to a day: the pieces that are ready with the rate of the
 * day they were ready, more or less by hand with a word, and one voucher for
 * each tailor (tailor_wage: Dr 5140 / Cr 2020). What was reckoned is never
 * reckoned again (lock, form key, unique index); undone, its pieces are free.
 * A piece without a rate waits until there is one. Added by hand (batch 38).
 */
final class Reckon
{
    /**
     * What a reckoning up to this day would be.
     *
     * @return array{people: array<string, array{party: Party, lines: list<array<string, mixed>>, sum: int, unrated: int, hr: bool, owed: int}>, names: array<string, int>, nobody: list<object>, unrated: array<string, int>}
     */
    public static function plan(Business $business, string $to, ?string $partyId = null): array
    {
        $table = Rates::table($business);
        $garments = TailorGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->get()->keyBy(fn (TailorGarment $g) => (string) $g->getKey());
        $out = ['people' => [], 'names' => [], 'nobody' => [], 'unrated' => []];
        $due = Pieces::due($business, $to, $partyId);
        $ids = $due->pluck('party_id')->filter()->push($partyId)->filter()->unique()->values();
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $ids)->orderBy('name')->get();
        $hr = WagePeople::paidInHr($business, $ids->all());
        $owed = WageBook::owed((string) $business->getKey(), $ids->all());

        foreach ($parties as $party) {
            $id = (string) $party->getKey();
            $out['people'][$id] = ['party' => $party, 'lines' => [], 'sum' => 0, 'unrated' => 0, 'hr' => in_array($id, $hr, true), 'owed' => $owed[$id] ?? 0];
        }

        foreach ($due as $p) {
            if ($p->party_id === null || ! isset($out['people'][$p->party_id])) {
                blank($p->worker_name) ? $out['nobody'][] = $p : $out['names'][$p->worker_name] = ($out['names'][$p->worker_name] ?? 0) + 1;

                continue;
            }

            $rate = Rates::find($table, $p->garment_id, $p->part, $p->party_id, (bool) $p->urgent, $p->done_on);
            $row = &$out['people'][$p->party_id];
            $row['lines'][] = ['piece_id' => $p->piece_id, 'tag' => $p->tag, 'garment_id' => $p->garment_id, 'garment' => $garments[$p->garment_id] ?? null, 'part' => $p->part, 'urgent' => (bool) $p->urgent, 'done_on' => $p->done_on, 'rate_id' => $rate['id'] ?? null, 'paisa' => $rate['paisa'] ?? null];
            $row['sum'] += $rate['paisa'] ?? 0;

            if ($rate === null) {
                $row['unrated']++;

                if (! $row['hr']) {
                    $what = $p->garment_id.'|'.$p->part;
                    $out['unrated'][$what] = ($out['unrated'][$what] ?? 0) + 1;
                }
            }
            unset($row);
        }

        return $out;
    }

    /**
     * @param  array<string, array{seen: int, add: int, add_words: ?string, less: int, less_words: ?string}>  $rows  party id => what the page showed, in paisa
     * @return Collection<int, TailorWageRun>
     *
     * @throws WageException hr_off, nobody, person, in_hr, moved, words, nothing, below|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function save(Business $business, string $to, array $rows, string $key, string $userId): Collection
    {
        return WageBook::locked($business, function () use ($business, $to, $rows, $key, $userId) {
            $id = (string) $business->getKey();
            $have = TailorWageRun::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $key)->with('party')->get();

            if ($have->isNotEmpty()) {
                return $have; // the same form sent twice
            }

            WagePeople::needHr($business, 'rows');
            $rows === [] && throw new WageException('nobody', [], 'rows');
            $one = count($rows) === 1 ? (string) array_key_first($rows) : null;
            $plan = self::plan($business, $to, $one)['people'];
            $done = collect();

            foreach ($rows as $partyId => $row) {
                $mine = $plan[$partyId] ?? null;

                if ($mine === null) {
                    $party = WagePeople::find($business, (string) $partyId) ?? throw new WageException('person', [], 'rows');
                    $mine = ['party' => $party, 'lines' => [], 'sum' => 0, 'hr' => WagePeople::paidInHr($business, [(string) $partyId]) !== []];
                }

                $name = $mine['party']->name;
                $mine['hr'] && throw new WageException('in_hr', ['name' => $name], 'rows.'.$partyId);
                $mine['sum'] === $row['seen'] || throw new WageException('moved', ['name' => $name], 'rows.'.$partyId);
                $done->push(self::keep($business, $mine['party'], $to, array_values(array_filter($mine['lines'], fn (array $l) => $l['paisa'] !== null)), $row, $key, $userId));
            }

            return $done;
        });
    }

    /** The reckoning was a mistake: its voucher goes, its pieces are free again; money that was given stays with him as an advance. @throws WageException undone|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(TailorWageRun $run, string $reason, string $userId): void
    {
        WageBook::locked((string) $run->business_id, function () use ($run, $reason, $userId) {
            $row = TailorWageRun::query()->withoutGlobalScope('business')->lockForUpdate()->with(['voucher', 'party'])->findOrFail($run->getKey());
            $row->stands() || throw new WageException('undone', [], 'reason');
            // With a voucher WageKeeper does the rest, as it does from any other page.
            $row->voucher === null ? self::free($row) : Vouchers::reverse($row->voucher, $reason, $userId);
            Audit::record('commerce.tailoring.wage.run_undone', $row, summary: __('tailor_wages.audit.run_undone', ['who' => $row->auditLabel()], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }

    /** The owner deletes the account: words about the tailors of the closed shops go; days and sums stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('tailor_wage_lines')->whereIn('business_id', clone $closed)->where('kind', TailorWageLine::HAND)->update(['words' => '-']);
        DB::table('tailor_wage_payments')->whereIn('business_id', clone $closed)->update(['note' => null]);
        DB::table('tailor_wage_rates')->whereIn('business_id', clone $closed)->update(['note' => null]);
    }

    /** Its pieces can be reckoned again. Called by undo() and WageKeeper. */
    public static function free(TailorWageRun $run): void
    {
        $run->forceFill(['undone_at' => now()])->save();
        TailorWageLine::query()->withoutGlobalScope('business')->where('run_id', $run->getKey())->update(['stands' => false, 'updated_at' => now()]);
    }

    /** @param list<array<string, mixed>> $lines @param array{add: int, add_words: ?string, less: int, less_words: ?string} $row */
    private static function keep(Business $business, Party $party, string $to, array $lines, array $row, string $key, string $userId): TailorWageRun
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
        [$pieces, $more] = [array_sum(array_column($lines, 'paisa')), array_sum(array_column($hand, 'paisa'))];
        $total = $pieces + $more;
        $total < 0 && throw new WageException('below', ['name' => $party->name], 'rows.'.$id);
        $voucher = $total === 0 ? null : Vouchers::create($business, 'tailor_wage', ['voucher_date' => $to, 'party_id' => $id, 'meta' => ['tailor_wage_to' => $to]], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, WageBook::COST)->getKey(), 'side' => 'debit', 'amount_paisa' => $total],
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, WageBook::OWED)->getKey(), 'side' => 'credit', 'amount_paisa' => $total],
        ], $userId);

        $run = new TailorWageRun;
        $run->forceFill([
            'business_id' => $business->getKey(), 'party_id' => $id, 'from_on' => $lines === [] ? $to : min(array_column($lines, 'done_on')), 'to_on' => $to, 'pieces' => count(array_unique(array_column($lines, 'piece_id'))),
            'pieces_paisa' => $pieces, 'hand_paisa' => $more, 'total_paisa' => $total, 'voucher_id' => $voucher?->getKey(), 'form_key' => $key, 'created_by' => $userId,
        ])->save();
        $base = ['business_id' => (string) $business->getKey(), 'run_id' => (string) $run->getKey(), 'stands' => true, 'created_at' => now(), 'updated_at' => now()];
        $all = [
            ...array_map(fn (array $l) => ['id' => (string) Str::uuid(), 'kind' => TailorWageLine::PIECE, 'piece_id' => $l['piece_id'], 'part' => $l['part'], 'tag' => $l['tag'], 'garment_id' => $l['garment_id'], 'rate_id' => $l['rate_id'], 'urgent' => $l['urgent'], 'done_on' => $l['done_on'], 'amount_paisa' => $l['paisa'], 'words' => null] + $base, $lines),
            ...array_map(fn (array $h) => ['id' => (string) Str::uuid(), 'kind' => TailorWageLine::HAND, 'piece_id' => null, 'part' => null, 'tag' => null, 'garment_id' => null, 'rate_id' => null, 'urgent' => false, 'done_on' => null, 'amount_paisa' => $h['paisa'], 'words' => $h['words']] + $base, $hand),
        ];

        foreach (array_chunk($all, 200) as $some) {
            DB::table('tailor_wage_lines')->insert($some);
        }

        $run->setRelation('party', $party)->setRelation('voucher', $voucher);
        Audit::record('commerce.tailoring.wage.run_saved', $run, summary: __('tailor_wages.audit.run_saved', ['who' => $run->auditLabel(), 'n' => Display::digits((string) $run->pieces)], 'bn'), business: $business);

        return $run;
    }
}
