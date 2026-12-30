<?php

namespace App\Modules\Livestock\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Items\Models\Item;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * LU · livestock_use (livestock_use.v1, M30.02): feed, medicine or lime out
 * of the own stock for an animal, a batch or a pond. Stock and books move as
 * in input_use (M06.03): each line consume_out at the moving average; Dr
 * 5981 or 5982 (meta expense_code) with the asset and, of a batch, its
 * operation / Cr the stock account of the item. Made and reversed only
 * through its record (Records). Added by hand (batch 25).
 */
final class LivestockUseType extends InputUseType
{
    public function key(): string
    {
        return 'livestock_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.livestock_use') ?? 'LU');
    }

    public function auditPrefix(): string
    {
        return 'agri.livestock.use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.livestock_use', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, max(10, (int) LivestockSettings::get('group_max'))]]);

        // Of one unit the header names it; of several animals (batch 35) or ponds (batch 47) at once each line does.
        $assets = $voucher->asset_id !== null ? collect([(string) $voucher->asset_id]) : $lines->map(fn ($l) => (string) $l->asset_id)->unique()->values();

        if ($assets->contains('') || LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('asset_id', $assets)->count() !== $assets->count()) {
            throw new VoucherException('unit_required', __('livestock.errors.unit'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('livestock.errors.stock_line'));
            }
        }
    }

    /** Several animals or ponds at once: the cost of each line stands on its own animal, or on the pond and its cycle. */
    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        if ($voucher->asset_id !== null) {
            return parent::ledgerLines($voucher, $lines);
        }

        $business = Business::query()->findOrFail($voucher->business_id);
        StockAccounts::ensureBooks($business);
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', $lines->pluck('item_id')->unique())->get()->keyBy('id');
        $movements = collect($voucher->getRelation('movements') ?? [])->values();
        $debits = $credits = [];

        foreach ($this->ofKind($lines, VoucherLine::ITEM)->values() as $i => $line) {
            $amount = isset($movements[$i]) ? abs((int) $movements[$i]->total_cost_paisa) : (int) $line->amount_paisa;

            if ($amount === 0) {
                continue;
            }

            $debits[] = ['account' => (string) data_get($line->meta, 'expense_code'), 'debit' => $amount, 'operation_id' => $line->operation_id, 'asset_id' => $line->asset_id, 'party_id' => null];
            $credit = StockAccounts::stockAccount($business, $items[$line->item_id]);
            $credits[$credit] ??= ['account' => $credit, 'credit' => 0, 'operation_id' => null, 'asset_id' => null, 'party_id' => null];
            $credits[$credit]['credit'] += $amount;
        }

        return [...$debits, ...array_values($credits)];
    }
}
