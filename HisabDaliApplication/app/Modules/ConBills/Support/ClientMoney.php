<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Models\ConBillPayment;
use App\Modules\ConBills\Models\ConDeduction;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Display;

/**
 * M45.05 The client's money, each step one voucher con_receipt with its row
 * in con_money_entries:
 *
 *     bill       pays bills: what came in, and what the client took off (VAT, income tax, more kept back, other with words)
 *     advance    before the work; taken off the bills later
 *     retention  what was kept back comes
 *     security   security money comes back
 *
 *     advance_back  of an advance, what was not worked off goes back to the client (batch 29)
 *
 * and what does not come back (retention_lost, security_lost: con_settle).
 * Also after a project is over: money comes late. Nothing is counted here;
 * what is owed and held is asked under the lock of the project. Added by
 * hand (batch 28).
 */
final class ClientMoney
{
    private const FOR = ['bill' => ConBooks::DUE, 'advance' => ConBooks::ADVANCE, 'retention' => ConBooks::RETENTION, 'security' => ConBooks::SECURITY];

    /** What a client may take off, by what the money is for. */
    public const PARTS = ['bill' => ['vat', 'tax', 'retention', 'other'], 'advance' => ['vat', 'tax'], 'retention' => ['vat', 'tax'], 'security' => []];

    /**
     * @param  array{kind: string, day: string, form_key: string, account_id?: ?string, cash: int, vat?: int, tax?: int, retention?: int, other?: int, other_words?: ?string, bill_id?: ?string, security_id?: ?string, note?: ?string, papers?: array<string, array{no?: ?string, on?: ?string, got?: bool}>}  $data  papers by vat and tax
     *
     * @throws BillException amount, more_than_due, party_less, more_than_held, before_bill, other_words, account, no_due
     */
    public static function receive(ConProject $project, array $data, string $userId): ConMoneyEntry
    {
        return ConBooks::once($project, ConMoneyEntry::class, $data['form_key'], function (ConProject $row, Business $business) use ($data, $userId) {
            $kind = $data['kind'];
            $part = fn (string $of) => in_array($of, self::PARTS[$kind], true) ? (int) ($data[$of] ?? 0) : 0;
            [$cash, $vat, $tax, $kept, $other] = [(int) $data['cash'], $part('vat'), $part('tax'), $part('retention'), $part('other')];
            $sum = $cash + $vat + $tax + $kept + $other;
            $words = trim((string) ($data['other_words'] ?? ''));

            $sum > 0 || throw new BillException('amount', [], 'cash');
            $other === 0 || $words !== '' || throw new BillException('other_words', [], 'other_words');
            $security = $kind === 'security' ? self::security($row, $data['security_id'] ?? null) : null;
            $pays = $kind === 'bill' ? self::share($row, $sum, $data['bill_id'] ?? null, $data['day']) : [];
            $kind === 'retention' && self::enough($sum, ConBooks::balance($row, ConBooks::RETENTION));
            $security !== null && self::enough($sum, Securities::held($security));
            $security !== null && $data['day'] < $security->given_on->toDateString() && throw new BillException('before_given', ['day' => Display::date($security->given_on)], 'day');

            $entry = self::row($row, $kind, $data, $sum, $userId)->forceFill(['cash_paisa' => $cash, 'retention_paisa' => $kept, 'other_paisa' => $other, 'other_words' => $other > 0 ? $words : null, 'security_id' => $security?->getKey()]);
            $treat = ['vat' => BillSettings::treat($business, 'vat'), 'tax' => BillSettings::treat($business, 'tax')];
            // What was taken off closes the sum as money does: payment lines on other accounts.
            $off = fn (string $code, int $amount, ?string $say = null) => $amount > 0 ? array_diff_key(ConBooks::line($business, $code, 'debit', $amount, $say), ['side' => 0]) : null;
            $lines = array_values(array_filter([
                $cash > 0 ? ConBooks::money($data['account_id'] ?? null, $cash) : null,
                $off($treat['vat'] === BillSettings::COST ? ConBooks::TAKEN : ConBooks::APART['vat'], $vat, __('con_bills.deduction.vat', [], 'bn')),
                $off($treat['tax'] === BillSettings::COST ? ConBooks::TAKEN : ConBooks::APART['tax'], $tax, __('con_bills.deduction.tax', [], 'bn')),
                $off(ConBooks::RETENTION, $kept), $off(ConBooks::OTHER, $other, $words),
            ]));
            $lines = array_map(fn (array $l) => ['line_kind' => VoucherLine::PAYMENT] + $l, $lines);
            $lines[] = ConBooks::line($business, self::FOR[$kind], 'credit', $sum);
            $voucher = ConBooks::write($business, 'con_receipt', $row, $data['day'], $lines, $userId, $data['note'] ?? null, ['con_entry_id' => (string) $entry->getKey(), 'for' => $kind], ConBooks::key($data['form_key']));
            $entry->forceFill(['voucher_id' => $voucher->getKey()])->save();

            foreach ($pays as $billId => $paisa) {
                (new ConBillPayment)->forceFill(['business_id' => $row->business_id, 'entry_id' => $entry->getKey(), 'bill_id' => $billId, 'amount_paisa' => $paisa])->save();
            }

            foreach (['vat' => $vat, 'tax' => $tax] as $of => $paisa) {
                if ($paisa > 0) {
                    $paper = $data['papers'][$of] ?? [];
                    (new ConDeduction)->forceFill(['business_id' => $row->business_id, 'project_id' => $row->getKey(), 'entry_id' => $entry->getKey(), 'kind' => $of, 'amount_paisa' => $paisa, 'treat' => $treat[$of], 'paper_no' => $paper['no'] ?? null, 'paper_on' => $paper['on'] ?? null,
                        'paper_got_at' => ($paper['got'] ?? false) ? now() : null, 'paper_got_by' => ($paper['got'] ?? false) ? $userId : null])->save();
                }
            }

            return $entry->setRelation('voucher', $voucher)->setRelation('project', $row);
        });
    }

    /**
     * The client gets back what is left of the advance, or some of it: Dr
     * 2190 / Cr money. Batch 29.
     *
     * @param  array{amount: int, day: string, account_id: string, form_key: string, note?: ?string}  $data
     *
     * @throws BillException amount, account, more_than_advance
     */
    public static function giveBack(ConProject $project, array $data, string $userId): ConMoneyEntry
    {
        return ConBooks::once($project, ConMoneyEntry::class, $data['form_key'], function (ConProject $row, Business $business) use ($data, $userId) {
            $data['amount'] > 0 || throw new BillException('amount', [], 'amount');
            // Also on that day: nothing goes back before it came.
            $left = min(-ConBooks::balance($row, ConBooks::ADVANCE), -ConBooks::balance($row, ConBooks::ADVANCE, $data['day']));
            $data['amount'] <= $left || throw new BillException('more_than_advance', ['amount' => Money::show(max(0, $left)), 'day' => Display::date(\Illuminate\Support\Carbon::parse($data['day']))], 'amount');

            $entry = self::row($row, ConMoneyEntry::ADVANCE_BACK, $data, $data['amount'], $userId)->forceFill(['cash_paisa' => $data['amount']]);
            $voucher = ConBooks::write($business, 'con_receipt', $row, $data['day'], [ConBooks::money($data['account_id'], $data['amount']), ConBooks::line($business, ConBooks::ADVANCE, 'debit', $data['amount'])],
                $userId, $data['note'] ?? null, ['con_entry_id' => (string) $entry->getKey(), 'for' => $entry->kind], ConBooks::key($data['form_key']));
            $entry->forceFill(['voucher_id' => $voucher->getKey()])->save();

            return $entry->setRelation('voucher', $voucher)->setRelation('project', $row);
        });
    }

    /**
     * Retention or security money that will not come back is a cost of the project now.
     *
     * @param  array{kind: string, amount: int, day: string, reason: string, form_key: string, security_id?: ?string}  $data  kind retention or security
     *
     * @throws BillException amount, more_than_held, reason
     */
    public static function lose(ConProject $project, array $data, string $userId): ConMoneyEntry
    {
        return ConBooks::once($project, ConMoneyEntry::class, $data['form_key'], function (ConProject $row, Business $business) use ($data, $userId) {
            $security = $data['kind'] === 'security' ? self::security($row, $data['security_id'] ?? null) : null;
            $data['amount'] > 0 || throw new BillException('amount', [], 'amount');
            self::enough($data['amount'], $security === null ? ConBooks::balance($row, ConBooks::RETENTION) : Securities::held($security), 'amount');
            mb_strlen(trim($data['reason'])) >= 3 || throw new BillException('reason', [], 'reason');

            $entry = self::row($row, $data['kind'].'_lost', $data + ['note' => $data['reason']], $data['amount'], $userId)->forceFill(['security_id' => $security?->getKey()]);
            $voucher = ConBooks::write($business, 'con_settle', $row, $data['day'], [
                ConBooks::line($business, ConBooks::LOST, 'debit', $data['amount'], $data['reason']),
                ConBooks::line($business, $security === null ? ConBooks::RETENTION : ConBooks::SECURITY, 'credit', $data['amount']),
            ], $userId, $data['reason'], ['con_entry_id' => (string) $entry->getKey(), 'for' => $entry->kind], ConBooks::key($data['form_key']));
            $entry->forceFill(['voucher_id' => $voucher->getKey()])->save();

            return $entry->setRelation('voucher', $voucher)->setRelation('project', $row);
        });
    }

    /** The entry a voucher belongs to. */
    public static function entryOf(Voucher $voucher): ?ConMoneyEntry
    {
        return in_array($voucher->voucher_type, ['con_receipt', 'con_settle'], true) ? ConMoneyEntry::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    // ------------------------------------------------------------------ parts

    /** Which bills a sum pays: the one named, else the oldest first. @return array<string, int> bill id => paisa */
    private static function share(ConProject $project, int $sum, ?string $billId, string $day): array
    {
        $bills = ConBill::query()->withoutGlobalScope('business')->where('project_id', $project->getKey())->where('state', ConBill::CERTIFIED)->when($billId, fn ($q) => $q->whereKey($billId))->orderBy('no')->get();
        $open = array_filter(Bills::dues($bills), fn (int $due) => $due > 0);
        $all = array_sum($open);
        $all > 0 || throw new BillException('no_due', [], 'cash');
        $sum <= $all || throw new BillException('more_than_due', ['amount' => Money::show($all)], 'cash');

        // Money that came in on another page is on the client's account, not on a bill.
        $party = max(0, SalesBook::receivable((string) $project->business_id, (string) $project->party_id));
        $sum <= $party || throw new BillException('party_less', ['amount' => Money::show($party)], 'cash');
        $out = [];

        foreach ($bills as $bill) {
            $take = min($sum, $open[(string) $bill->getKey()] ?? 0);

            if ($take > 0) {
                $day >= $bill->certified_on->toDateString() || throw new BillException('before_bill', ['bill' => $bill->label(), 'day' => Display::date($bill->certified_on)], 'day');
                $out[(string) $bill->getKey()] = $take;
                $sum -= $take;
            }
        }

        return $out;
    }

    private static function security(ConProject $project, ?string $id): ConSecurity
    {
        $row = $id === null ? null : ConSecurity::query()->withoutGlobalScope('business')->where('project_id', $project->getKey())->where('form', 'money')->find($id);

        return $row ?? throw new BillException('security', [], 'security_id');
    }

    private static function enough(int $sum, int $held, string $field = 'cash'): void
    {
        $sum <= $held || throw new BillException('more_than_held', ['amount' => Money::show(max(0, $held))], $field);
    }

    /** @param array<string, mixed> $data */
    private static function row(ConProject $project, string $kind, array $data, int $sum, string $userId): ConMoneyEntry
    {
        $entry = new ConMoneyEntry;
        $entry->forceFill(['id' => $entry->newUniqueId(), 'business_id' => $project->business_id, 'project_id' => $project->getKey(), 'kind' => $kind, 'day' => $data['day'], 'amount_paisa' => $sum, 'cash_paisa' => 0, 'retention_paisa' => 0, 'other_paisa' => 0,
            'note' => blank($data['note'] ?? null) ? null : mb_substr((string) $data['note'], 0, 200), 'form_key' => ConBooks::key($data['form_key']), 'created_by' => $userId]);

        return $entry;
    }
}
