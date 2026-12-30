<?php

namespace App\Modules\MedReturns\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * RG · med_return_end (med_return_end.v1, M83.04): what the company said to
 * medicine that was given back (RK), for all of it or a part.
 *
 *   account line 1195, credit   what that part had cost; the sum of the voucher
 *   account line 2010, debit    taken off what the shop owes the company
 *   payment lines               money that came
 *   item lines                  goods that came instead (a new lot, meta new_lot), or came
 *                               back (their own lot, meta lot_id): adjust_in at the worth of the line
 *   5230                        the difference: debit when less came than it had cost, credit when more
 *
 * So 1195 of a paper is exactly 0 when all of it is answered. Only Returns
 * writes it. [To confirm with the accountant, G4: the difference on 5230.]
 * Added by hand (batch 46).
 */
final class MedReturnEndType extends BaseVoucherType
{
    public const OWED = '2010';

    public const LOST = '5230';

    public function key(): string
    {
        return 'med_return_end';
    }

    public function auditPrefix(): string
    {
        return 'commerce.pharmacy.return.ended';
    }

    /** The sum is what the goods had cost: the line on 1195 carries meta.side in. */
    public function subtotalMode(): string
    {
        return 'in_side';
    }

    /** Money that came may be more than the goods had cost. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return min((int) $this->ofKind($lines, VoucherLine::PAYMENT)->sum('amount_paisa'), (int) $lines->filter(fn ($l) => data_get($l->meta, 'side') === 'in')->sum('amount_paisa'));
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.med_return_end', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 2], VoucherLine::PAYMENT => [0, 1], VoucherLine::ITEM => [0, 200]]);

        if ($voucher->party_id === null) {
            throw new VoucherException('party_required', __('med_returns.errors.party'), ['field' => 'party_id']);
        }

        $waits = 0;

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $code = $this->account($voucher, $line->account_id)->code;
            $waits += $code === MedReturnType::WAITS ? 1 : 0;

            if (! ($code === MedReturnType::WAITS && $line->side === 'credit') && ! ($code === self::OWED && $line->side === 'debit' && (int) $line->amount_paisa > 0)) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }

        if ($waits !== 1) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }
        $this->requirePositive($this->ofKind($lines, VoucherLine::PAYMENT));

        foreach ($this->ofKind($lines, VoucherLine::ITEM) as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0 || (blank(data_get($line->meta, 'lot_id')) && ! is_array(data_get($line->meta, 'new_lot')))) {
                throw new VoucherException('bad_line', __('med_returns.errors.stock_line'));
            }
        }
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        $moves = [];

        foreach ($this->ofKind($lines, VoucherLine::ITEM) as $line) {
            $lot = ! LotTracker::ready() ? [] : (filled($id = data_get($line->meta, 'lot_id')) ? ['lot_id' => (string) $id] : ['new_lot' => array_filter([
                'lot_no' => data_get($line->meta, 'new_lot.lot_no'), 'expires_on' => data_get($line->meta, 'new_lot.expires_on'),
                'party_id' => $voucher->party_id, 'source_type' => 'return', 'source_number' => $voucher->number,
            ], filled(...))]);
            $moves[] = [
                'item' => $line->item_id, 'store' => $line->stock_location_id, 'type' => 'adjust_in', 'total_paisa' => (int) $line->amount_paisa,
                'qty_base' => Num::parse((string) $line->qty_base, Num::QTY), 'qty' => (string) $line->qty, 'unit_id' => $line->unit_id, 'factor' => Num::parse((string) ($line->factor ?? '1'), Num::FACTOR),
            ] + $lot;
        }

        return $moves;
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $business = Business::query()->findOrFail($voucher->business_id);
        StockAccounts::ensureBooks($business);
        $itemLines = $this->ofKind($lines, VoucherLine::ITEM)->values();
        $items = Item::withoutGlobalScope('business')->whereIn('id', $itemLines->pluck('item_id')->unique()->all())->get()->keyBy('id');
        $movements = collect($voucher->getRelation('movements') ?? [])->values();
        $none = ['party_id' => null, 'operation_id' => null, 'asset_id' => null];
        $rows = [];
        // What it had cost, less all that came for it.
        $lost = 0;

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $sum = (int) $line->amount_paisa;
            $lost += $line->side === 'credit' ? $sum : -$sum;
            $sum === 0 || $rows[] = ['account' => $line->account_id, $line->side => $sum, 'party_id' => $voucher->party_id] + $none;
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $lost -= (int) $line->amount_paisa;
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa] + $none;
        }

        $stock = [];

        foreach ($itemLines as $i => $line) {
            $worth = isset($movements[$i]) ? abs((int) $movements[$i]->total_cost_paisa) : (int) $line->amount_paisa;
            $account = StockAccounts::stockAccount($business, $items[$line->item_id]);
            $stock[$account] = ($stock[$account] ?? 0) + $worth;
            $lost -= $worth;
        }

        foreach (array_filter($stock) as $account => $sum) {
            $rows[] = ['account' => (string) $account, 'debit' => $sum] + $none;
        }

        if ($lost !== 0) {
            $rows[] = ['account' => self::LOST, $lost > 0 ? 'debit' : 'credit' => abs($lost)] + $none;
        }

        return $rows;
    }
}
