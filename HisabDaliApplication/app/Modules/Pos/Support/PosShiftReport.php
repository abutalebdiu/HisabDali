<?php

namespace App\Modules\Pos\Support;

use App\Models\Account;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Pos\Models\PosShift;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M14.05 The figures of one shift. Written by hand (batch 10).
 *
 *  - Bills: the POS sales marked with the shift (vouchers.meta
 *    pos.shift_id); a reversed bill is counted apart and in no sum.
 *  - Money by account: what those bills took on each account (cash, bKash,
 *    bank), after the change given back.
 *  - Returns: sale returns made during the shift against bills of this
 *    outlet.
 *  - Cash: every movement of the outlet's cash account in the books since
 *    the opening, grouped by kind of entry, with this shift's bills apart.
 *    The rows are for reading; expected cash itself is only opening cash +
 *    (books now − books at opening), and whatever the rows do not explain
 *    is shown as "other" so the column always adds up.
 *
 * At closing the result is kept on the shift (pos_shifts.summary).
 */
final class PosShiftReport
{
    /**
     * @param  int  $book  balance of the shift's cash account now, in paisa
     * @return array{
     *     bills: array{count: int, reversed: int, offline: int, discount: int, vat: int, total: int, paid: int, due: int},
     *     payments: list<array{account_id: string, name_bn: string, name_en: string, amount: int, cash: bool}>,
     *     returns: array{count: int, total: int, refunded: int},
     *     cashiers: list<array{name: string, count: int, total: int}>,
     *     cash: array{opening: int, bills: int, rows: list<array{type: string, in: int, out: int}>, other: int, expected: int},
     *     at: string
     * }
     */
    public static function for(PosShift $shift, int $book, ?CarbonInterface $until = null): array
    {
        $until ??= $shift->closed_at ?? now();
        $bills = self::bills($shift)->get(['id', 'status', 'discount_paisa', 'total_paisa', 'paid_paisa', 'meta', 'created_by']);
        $good = $bills->where('status', Voucher::POSTED);
        $payments = self::payments($shift);
        $drawerId = (string) $shift->payment_account_id;

        $names = User::query()->whereIn('id', $good->pluck('created_by')->filter()->unique()->values())->pluck('name', 'id');

        return [
            'bills' => [
                'count' => $good->count(),
                'reversed' => $bills->count() - $good->count(),
                'offline' => $good->filter(fn (Voucher $v) => (bool) data_get($v->meta, 'pos.offline'))->count(),
                'discount' => (int) $good->sum('discount_paisa'),
                'vat' => (int) $good->sum(fn (Voucher $v) => (int) data_get($v->meta, 'vat_total_paisa', 0)),
                'total' => (int) $good->sum('total_paisa'),
                'paid' => (int) $good->sum('paid_paisa'),
                // Batch 26 (M42.03): what packages of a salon paid is no due.
                'due' => (int) $good->sum('total_paisa') - (int) $good->sum('paid_paisa') - \App\Modules\SalonBills\Support\Bills::paidByPackages($good->modelKeys()),
            ],
            'payments' => $payments,
            'returns' => self::returns($shift, $until),
            'cashiers' => $good->groupBy(fn (Voucher $v) => (string) $v->created_by)
                ->map(fn ($rows, $id) => ['name' => (string) ($names[$id] ?? '—'), 'count' => $rows->count(), 'total' => (int) $rows->sum('total_paisa')])
                ->sortByDesc('total')->values()->all(),
            'cash' => self::cash($shift, $book, $until, (int) collect($payments)->where('account_id', $drawerId)->sum('amount')),
            'at' => $until->toIso8601String(),
        ];
    }

    /** Bills of a closed shift that reached the server after it was closed (made offline, M14.06). @return array{count: int, total: int} */
    public static function late(PosShift $shift): array
    {
        if ($shift->closed_at === null) {
            return ['count' => 0, 'total' => 0];
        }

        $row = self::bills($shift)->where('status', Voucher::POSTED)->where('created_at', '>', $shift->closed_at)
            ->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(total_paisa), 0) AS total')->first();

        return ['count' => (int) ($row->n ?? 0), 'total' => (int) ($row->total ?? 0)];
    }

    /** The shift's POS bills, reversed ones too. */
    public static function bills(PosShift $shift): Builder
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $shift->business_id)
            ->where('voucher_type', 'sale')->where('meta->pos->shift_id', (string) $shift->getKey());
    }

    /** @return list<array{account_id: string, name_bn: string, name_en: string, amount: int, cash: bool}> */
    private static function payments(PosShift $shift): array
    {
        $sums = VoucherLine::withoutGlobalScope('business')->where('business_id', $shift->business_id)
            ->where('line_kind', VoucherLine::PAYMENT)
            ->whereIn('voucher_id', self::bills($shift)->where('status', Voucher::POSTED)->select('id'))
            ->toBase()->selectRaw('account_id, SUM(amount_paisa) AS amount')->groupBy('account_id')->pluck('amount', 'account_id');

        if ($sums->isEmpty()) {
            return [];
        }

        return Account::withoutGlobalScope('business')->whereIn('id', $sums->keys()->all())->orderBy('code')->get()
            ->map(fn (Account $a) => [
                'account_id' => (string) $a->getKey(),
                'name_bn' => (string) $a->name_bn,
                'name_en' => (string) $a->name_en,
                'amount' => (int) $sums[(string) $a->getKey()],
                'cash' => (string) $a->getKey() === (string) $shift->payment_account_id,
            ])->values()->all();
    }

    /** @return array{count: int, total: int, refunded: int} */
    private static function returns(PosShift $shift, CarbonInterface $until): array
    {
        $row = Voucher::withoutGlobalScope('business')->where('business_id', $shift->business_id)
            ->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)
            ->where('created_at', '>=', $shift->opened_at)->where('created_at', '<=', $until)
            ->whereIn('ref_voucher_id', Voucher::withoutGlobalScope('business')->where('business_id', $shift->business_id)
                ->where('voucher_type', 'sale')->where('meta->outlet_id', (string) $shift->pos_outlet_id)->select('id'))
            ->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(total_paisa), 0) AS total, COALESCE(SUM(paid_paisa), 0) AS paid')->first();

        return ['count' => (int) ($row->n ?? 0), 'total' => (int) ($row->total ?? 0), 'refunded' => (int) ($row->paid ?? 0)];
    }

    /**
     * The cash account's movements during the shift, by kind of entry.
     *
     * @return array{opening: int, bills: int, rows: list<array{type: string, in: int, out: int}>, other: int, expected: int}
     */
    private static function cash(PosShift $shift, int $book, CarbonInterface $until, int $billCash): array
    {
        $accountId = (string) $shift->payment_account_id;

        $found = DB::table('ledger_lines')
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->leftJoin('vouchers', 'vouchers.id', '=', 'ledger_entries.voucher_id')
            ->where('ledger_lines.business_id', $shift->business_id)
            ->where('ledger_lines.account_id', $accountId)
            ->where('ledger_entries.posted_at', '>=', $shift->opened_at)
            ->where('ledger_entries.posted_at', '<=', $until)
            ->where('ledger_lines.entry_date', '<=', $until->copy()->timezone('Asia/Dhaka')->toDateString())
            ->groupBy('vouchers.voucher_type')
            ->selectRaw('vouchers.voucher_type AS type, SUM(ledger_lines.debit) AS money_in, SUM(ledger_lines.credit) AS money_out')
            ->get();

        $rows = [];
        $explained = $billCash;

        foreach ($found as $row) {
            $in = (int) $row->money_in;
            $out = (int) $row->money_out;
            $type = (string) ($row->type ?? '');

            if ($type === 'sale') {
                // This shift's own bills have their own line; what is left are other sales and bills of an earlier
                // shift that arrived late (M14.06), and bills reversed today (in and out).
                $in -= $billCash;
                $type = 'other_sale';
                if ($in < 0) {
                    $out -= $in;
                    $in = 0;
                }
            }

            if ($in === 0 && $out === 0) {
                continue;
            }

            $rows[] = ['type' => $type === '' ? 'entry' : $type, 'in' => $in, 'out' => $out];
            $explained += $in - $out;
        }

        usort($rows, fn (array $a, array $b) => ($b['in'] + $b['out']) <=> ($a['in'] + $a['out']));
        $moved = $book - $shift->opening_book_paisa;

        return [
            'opening' => $shift->opening_cash_paisa,
            'bills' => $billCash,
            'rows' => $rows,
            'other' => $moved - $explained,
            'expected' => PosShifts::expected($shift, $book),
        ];
    }

    /** The label of one cash row in the reader's language. */
    public static function rowLabel(string $type, ?string $locale = null): string
    {
        if (in_array($type, ['other_sale', 'entry'], true)) {
            return (string) __('pos_shifts.cash_rows.'.$type, [], $locale);
        }

        $key = 'vouchers.types.'.$type;
        $text = __($key, [], $locale);

        return is_string($text) && $text !== $key ? $text : (string) __('pos_shifts.cash_rows.entry', [], $locale);
    }
}
