<?php

namespace App\Modules\CoopSavings\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\CoopSavings\Models\CoopSavingSheet;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M49.02 Savings and fines taken: a whole sheet in one press, one voucher
 * for each member who paid, all or nobody, once for a form. With PayBacks the
 * only writer of coop_saving_sheets and coop_saving_rows.
 *
 *     coop_saving: Dr money (from before HisabDali: 3030) / Cr 2200 the member, Cr 4978 fine
 *
 * More than was asked for is paid ahead. The fine is what who collects
 * writes, and income only now that it is paid; it is never taken from the
 * savings. Added by hand (batch 30).
 */
final class Collect
{
    /**
     * @param  array<string, array{main?: ?int, second?: ?int, fine?: ?int, why?: ?string}>  $rows  party id => paisa; null = nothing written there
     * @param  array{account_id: string, day: string, key: string, counted?: ?int, counted_yes?: bool, group?: ?string, note?: ?string}  $form
     *
     * @throws CoopException|VoucherException|PostingException nobody_came, not_member, sum_max, fine_why, counted
     */
    public static function take(Business $business, array $rows, array $form, string $userId): CoopSavingSheet
    {
        return self::sheet($business, CoopSavingSheet::COLLECT, $form, $userId, function (CoopSavingSheet $sheet) use ($business, $rows, $form, $userId) {
            $rows = array_filter($rows, fn (array $r) => (int) ($r['main'] ?? 0) + (int) ($r['second'] ?? 0) + (int) ($r['fine'] ?? 0) > 0);
            $rows === [] && throw Savings::no('nobody_came', [], 'rows');
            $people = self::people($business, array_keys($rows));
            $states = Savings::states($business, array_keys($people), $form['day']);
            $rule = Fines::rule($business);
            $needsWhy = (bool) (CoopSettings::of($business)['fine_reason'] ?? false);
            $total = 0;

            foreach ($people as $id => $party) {
                $row = $rows[$id];
                $fine = (int) ($row['fine'] ?? 0);
                $asked = Fines::ask($rule, $states[$id][Savings::MAIN] ?? null, $form['day']);

                if ($needsWhy && $fine < $asked['paisa'] && blank($row['why'] ?? null)) {
                    throw Savings::no('fine_why', ['name' => (string) $party->name, 'sum' => Money::show($asked['paisa'])], 'rows.'.$id.'.why');
                }

                $write = [];

                foreach (Savings::SERIES as $series) {
                    $sum = (int) ($row[$series] ?? 0);
                    $first = $series === Savings::MAIN;

                    if ($sum > 0 || ($first && $fine > 0)) {
                        $write[$series] = ['way' => CoopSavingRow::IN, 'saving_paisa' => $sum, 'fine_paisa' => $first ? $fine : 0, 'loose' => ! isset($states[$id][$series])]
                            // Settled now, also when less was taken or it was left out.
                            + ($first ? ['fine_asked_paisa' => $asked['paisa'], 'fined_until' => $asked['until'], 'fine_why' => $fine < $asked['paisa'] ? ($row['why'] ?? null) : null] : []);
                    }
                }

                $total += array_sum(array_column($write, 'saving_paisa')) + $fine;
                self::voucher($business, $sheet, $party, $write, $form['account_id'], $fine, array_map(fn (array $s) => $s['name'], $states[$id] ?? []), $userId);
            }

            if (($form['counted'] ?? null) !== null && $form['counted'] !== $total && ! ($form['counted_yes'] ?? false)) {
                throw Savings::no($form['counted'] > $total ? 'counted_more' : 'counted_less', ['counted' => Money::show($form['counted']), 'total' => Money::show($total), 'gap' => Money::show(abs($form['counted'] - $total))], 'counted');
            }

            Audit::record('community.association.saving.collected', $sheet, summary: __('coop_savings.audit.collected', ['n' => Display::number(count($people)), 'date' => Display::date($sheet->day)], 'bn'), meta: ['members' => count($people)], business: $business);
        });
    }

    /**
     * What members had saved before HisabDali: once for a member and a kind.
     * No money moves: the cash of that time is written with the opening
     * balances of the accounts (M13.08), both against 3030.
     *
     * @param  array<string, array{main?: ?int, second?: ?int}>  $rows  party id => paisa
     * @param  array{day: string, key: string}  $form
     *
     * @throws CoopException nobody_old, not_member, old_there
     */
    public static function old(Business $business, array $rows, array $form, string $userId): CoopSavingSheet
    {
        return self::sheet($business, CoopSavingSheet::OLD, ['account_id' => null] + $form, $userId, function (CoopSavingSheet $sheet) use ($business, $rows, $userId) {
            $rows = array_filter($rows, fn (array $r) => (int) ($r['main'] ?? 0) + (int) ($r['second'] ?? 0) > 0);
            $rows === [] && throw Savings::no('nobody_old', [], 'rows');
            $people = self::people($business, array_keys($rows));
            $have = CoopSavingRow::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', array_keys($people))->where('way', CoopSavingRow::OLD)->standing()->get()->groupBy(fn (CoopSavingRow $r) => (string) $r->party_id);
            $names = Savings::states($business, array_keys($people), CoopSettings::today());

            foreach ($people as $id => $party) {
                $write = [];

                foreach (Savings::SERIES as $series) {
                    if (($sum = (int) ($rows[$id][$series] ?? 0)) > 0) {
                        $have->get($id)?->contains(fn (CoopSavingRow $r) => $r->series === $series) && throw Savings::no('old_there', ['name' => (string) $party->name], 'rows.'.$id.'.'.$series);
                        $write[$series] = ['way' => CoopSavingRow::OLD, 'saving_paisa' => $sum];
                    }
                }

                self::voucher($business, $sheet, $party, $write, null, 0, array_map(fn (array $s) => $s['name'], $names[$id] ?? []), $userId);
            }

            Audit::record('community.association.saving.old', $sheet, summary: __('coop_savings.audit.old', ['n' => Display::number(count($people))], 'bn'), meta: ['members' => count($people)], business: $business);
        });
    }

    /** One member's entry was a mistake. @throws \App\Modules\Vouchers\Support\VoucherException undone, or SavingKeeper: spent */
    public static function undo(CoopSavingRow $row, string $reason, string $userId): void
    {
        Vouchers::reverse($row->voucher, $reason, $userId);
        Audit::record('community.association.saving.undone', $row, summary: __('coop_savings.audit.undone', ['name' => (string) $row->party?->name], 'bn'), meta: ['reason' => $reason, 'day' => $row->day->toDateString()], business: (string) $row->business_id);
    }

    /** All of a sheet that still stands, all or nothing. */
    public static function undoAll(CoopSavingSheet $sheet, string $reason, string $userId): int
    {
        return DB::transaction(function () use ($sheet, $reason, $userId) {
            Members::lock($sheet->business);
            $left = $sheet->rows()->standing()->with(['party', 'voucher'])->orderBy('party_id')->get()->unique('voucher_id');
            $left->isEmpty() && throw Savings::no('undone');
            $left->each(fn (CoopSavingRow $r) => self::undo($r, $reason, $userId));

            return $left->count();
        });
    }

    /** Batch 31 (M49.05): shared profit put into the main saving; the voucher (coop_profit_pay) is made by CoopProfit\Support\Payouts. It pays no due day of an agreement. */
    public static function fromProfit(Voucher $voucher, Party $party, int $paisa, string $day): void
    {
        (new CoopSavingRow)->forceFill(['business_id' => $voucher->business_id, 'party_id' => $party->getKey(), 'voucher_id' => $voucher->getKey(), 'series' => Savings::MAIN, 'way' => CoopSavingRow::IN, 'day' => $day, 'saving_paisa' => $paisa, 'loose' => true])->save();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $form @param \Closure(CoopSavingSheet): void $write */
    private static function sheet(Business $business, string $kind, array $form, string $userId, \Closure $write): CoopSavingSheet
    {
        return DB::transaction(function () use ($business, $kind, $form, $userId, $write) {
            // Everybody who writes savings waits here; the same form then finds what the first one did.
            Members::lock($business);
            $before = CoopSavingSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $form['key'])->first();

            if ($before !== null) {
                return $before;
            }

            $sheet = new CoopSavingSheet;
            $sheet->forceFill(['business_id' => $business->getKey(), 'kind' => $kind, 'day' => $form['day'], 'account_id' => $form['account_id'], 'group_words' => blank($form['group'] ?? null) ? null : mb_substr((string) $form['group'], 0, 80), 'counted_paisa' => $form['counted'] ?? null,
                'note' => blank($form['note'] ?? null) ? null : mb_substr((string) $form['note'], 0, 150), 'form_key' => $form['key'], 'created_by' => $userId])->save();
            $write($sheet);

            return $sheet;
        });
    }

    /** Members of now, by number. @param list<string> $ids @return array<string, Party> */
    private static function people(Business $business, array $ids): array
    {
        $people = Members::active($business)->toBase()->keyBy(fn (Party $p) => (string) $p->getKey())->only($ids);
        $people->count() === count($ids) || throw Savings::no('not_now', [], 'rows');

        return $people->all();
    }

    /** @param array<string, array<string, mixed>> $write series => columns @param array<string, string> $names */
    private static function voucher(Business $business, CoopSavingSheet $sheet, Party $party, array $write, ?string $accountId, int $fine, array $names, string $userId): Voucher
    {
        $most = (int) CoopSettings::get('money_max') * 100;
        $line = fn (string $account, string $side, int $sum, ?string $words = null) => $sum > $most ? throw Savings::no('sum_max', ['name' => (string) $party->name, 'most' => Money::show($most)], 'rows') : ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'side' => $side, 'amount_paisa' => $sum, 'description' => $words];
        $savings = (string) SystemAccounts::ensure($business, Savings::ACCOUNT)->getKey();
        $lines = [];

        foreach ($write as $series => $row) {
            $row['saving_paisa'] > 0 && $lines[] = $line($savings, 'credit', $row['saving_paisa'], $series === Savings::MAIN ? null : mb_substr($names[$series] ?? Savings::name($series), 0, 100));
        }

        $fine > 0 && $lines[] = $line((string) SystemAccounts::ensure($business, Savings::FINES)->getKey(), 'credit', $fine);
        $money = $accountId ?? (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', (string) VoucherSettings::get('accounts.opening_equity'))->value('id');
        array_unshift($lines, $line($money, 'debit', array_sum(array_column($lines, 'amount_paisa'))));

        $voucher = Vouchers::create($business, 'coop_saving', ['voucher_date' => $sheet->day->toDateString(), 'party_id' => (string) $party->getKey(), 'notes' => $sheet->note, 'meta' => ['sheet_id' => (string) $sheet->getKey()] + ($accountId === null ? ['old' => true] : [])], $lines, $userId);

        foreach ($write as $series => $row) {
            (new CoopSavingRow)->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'sheet_id' => $sheet->getKey(), 'voucher_id' => $voucher->getKey(), 'series' => $series, 'day' => $sheet->day->toDateString()] + $row)->save();
        }

        return $voucher;
    }
}
