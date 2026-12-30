<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Hatchery\Models\HatchMove;
use App\Modules\Hatchery\Models\HatchSale;
use App\Modules\Hatchery\Models\HatchSaleLine;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.05 The only writer of hatch_sales and hatch_sale_lines: spawn and fry
 * sold to one buyer on one paper.
 *
 *  - One voucher livestock_sale (4985) with a line for each row, each on the
 *    operation of its round, so that the income of a round is there for M85.06.
 *  - Extra pieces that are given free leave the lot too and stand on the row.
 *  - Taking it back gives money and fish back together, from this page or
 *    from the page of the voucher (HatchKeeper).
 *  - Lock order: the business, the lots by id, then the books.
 *
 * Added by hand (batch 47).
 */
final class HatchSales
{
    /**
     * $data: form_key, day, lines (list of lot_id, qty as said, unit, rate_paisa,
     * free (pieces or grams)), party_id or party_name, pay (now|part|due),
     * paid_paisa, payment_account_id, carriage_paisa, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws HatchException lines, lot, gone, unit, whole, qty, short, rate, day_ahead, day_before; and those of HatchMoney
     */
    public static function write(Business $business, array $data, ?string $userId): HatchSale
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $again = self::query($business)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            // The number of a row stays, so that a refusal stands at its own row.
            $rows = (array) ($data['lines'] ?? []);
            $rows === [] && throw new HatchException('lines', [], 'lines');
            $lots = Lots::lockAll((string) $business->getKey(), array_values(array_unique(array_column($rows, 'lot_id'))));
            $day = HatchSettings::day((string) $data['day']);
            $sale = new HatchSale;
            $sale->forceFill(['business_id' => $business->getKey(), 'form_key' => $data['form_key'], 'day' => $day, 'total_paisa' => 0, 'carriage_paisa' => (int) ($data['carriage_paisa'] ?? 0), 'note' => HatchPlaces::words($data['note'] ?? null, 300), 'created_by' => $userId])->save();
            $books = [];
            $total = 0;

            foreach ($rows as $i => $r) {
                $lot = $lots[(string) $r['lot_id']]->loadMissing('run.operation');
                $at = 'lines.'.$i.'.';
                $lot->isUndone() && throw new HatchException('gone', [], $at.'lot_id');
                $size = HatchSaleLine::UNITS[$lot->stage][$r['unit']] ?? throw new HatchException('unit', ['lot' => HatchWords::lot($lot)], $at.'unit');
                $qty = Lots::base((string) $r['qty'], $size, $at.'qty');
                $free = max(0, (int) ($r['free'] ?? 0));
                $rate = (int) $r['rate_paisa'];
                $qty > 0 || throw new HatchException('qty', [], $at.'qty');
                $amount = Num::mulDiv($qty, $rate, $size);
                $amount > 0 || throw new HatchException('rate', [], $at.'rate');
                $line = new HatchSaleLine;
                $line->forceFill(['business_id' => $business->getKey(), 'hatch_sale_id' => $sale->getKey(), 'hatch_lot_id' => $lot->getKey(), 'line_no' => count($books) + 1, 'said_qty' => $r['qty'], 'said_unit' => $r['unit'], 'qty' => $qty, 'free_qty' => $free, 'rate_paisa' => $rate, 'amount_paisa' => $amount])->save();
                Lots::out($lot, 'sold', $qty + $free, $day, ['hatch_sale_line_id' => (string) $line->getKey()], $userId, $at.'qty');
                $line->setRelation('lot', $lot);
                $books[] = ['amount_paisa' => $amount, 'words' => HatchWords::lot($lot, 'bn').' '.HatchWords::said($line, 'bn'), 'operation_id' => (string) $lot->run->operation_id];
                $total += $amount;
            }

            $voucher = HatchMoney::sale($business, $books, ['meta' => ['hatch_sale_id' => (string) $sale->getKey()]] + $data, $userId);
            $sale->forceFill(['voucher_id' => $voucher->getKey(), 'party_id' => $voucher->party_id, 'total_paisa' => $total])->save();
            Audit::record('agri.fishery.hatchery.sale.created', $sale->setRelation('voucher', $voucher), summary: (string) __('hatchery.audit.sale', ['number' => $voucher->number], 'bn'), meta: ['total_paisa' => $total, 'rows' => count($rows)], business: $business);

            return $sale;
        });
    }

    /** @throws HatchException undone */
    public static function undo(HatchSale $given, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            $sale = self::hold($given);
            $sale->isUndone() && throw new HatchException('undone', [], 'reason');
            self::release($sale, $reason, $userId);
            $voucher = $sale->voucher;
            $voucher !== null && $voucher->status === Voucher::POSTED && Vouchers::reverse($voucher, $reason, $userId);
            $given->setRawAttributes($sale->getAttributes(), true);
        });
    }

    /** The fish are in their lots again: for undo() and HatchKeeper, inside their transaction. */
    public static function release(HatchSale $sale, string $reason, ?string $userId): void
    {
        if ($sale->isUndone()) {
            return;
        }

        $sale->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 300)])->save();
        HatchMove::query()->withoutGlobalScope('business')->standing()->whereIn('hatch_sale_line_id', $sale->lines()->select('id'))->with('lot')->get()->each(fn (HatchMove $m) => Lots::cross($m, $reason, $userId));
        Audit::record('agri.fishery.hatchery.sale.undone', $sale, summary: (string) __('hatchery.audit.sale_undone', ['number' => $sale->voucher?->number, 'reason' => $reason], 'bn'), business: (string) $sale->business_id);
    }

    /** The business, the lots, then the sale: as when it is written. */
    public static function hold(HatchSale $sale): HatchSale
    {
        Lots::lockAll((string) $sale->business_id, array_values(array_unique(HatchSaleLine::query()->withoutGlobalScope('business')->where('hatch_sale_id', $sale->getKey())->pluck('hatch_lot_id')->map(fn ($id) => (string) $id)->all())));

        return HatchSale::query()->withoutGlobalScope('business')->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @return Builder<HatchSale> */
    public static function query(Business $business): Builder
    {
        return HatchSale::query()->withoutGlobalScope('business')->where('hatch_sales.business_id', $business->getKey());
    }

    public static function find(Business $business, mixed $id): HatchSale
    {
        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return self::query($business)->with(['lines.lot.run.operation', 'party', 'voucher', 'creator:id,name'])->findOrFail($id);
    }
}
