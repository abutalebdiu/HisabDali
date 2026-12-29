<?php

namespace App\Modules\BrickSales\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickSales\Models\BrickSale;
use App\Modules\BrickSeasons\Support\BrickException;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SiteCredits\Support\SiteSales;
use App\Modules\SiteDeliveries\Support\HireItem;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M72.04 Selling bricks: an ordinary sale of the app (SalesService) with a
 * line for each class in thousands, so that the rate people speak in stands
 * on the bill, and the truck beside it. The only writer of brick_sales.
 *
 *  - The hire a buyer pays is a line of its own on the bill (the service
 *    "গাড়ি ভাড়া" of M64.03).
 *  - Money the buyer gave ahead (M12.02) is taken first when he wants it: that
 *    part of the sale is left owed and his money is set against it. No money
 *    moves for it a second time.
 *  - Not enough bricks, the discount of a role, the credit limit, VAT: the
 *    common rules. Returns and taking back: the common pages.
 *
 * Added by hand (batch 43).
 */
final class BrickSales
{
    public const PAY = ['now', 'part', 'due'];

    /**
     * $data: form_key, day, rows (class id => [pieces, rate (taka for a thousand)]), store, party_id or new_party_name and
     * new_party_mobile, truck, driver, place, hire and discount (taka), pay (now|part|due, of what is left after the money given
     * ahead), paid (taka), account_id, use_advance, words, override_reason. The same form once more gives the sale that is there.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BrickException off, nothing, class, no_rate, paid|\App\Modules\Sales\Support\SalesException|\App\Modules\Stock\Support\StockException|\App\Modules\Vouchers\Support\VoucherException
     */
    public static function write(Business $b, array $data, string $userId): BrickSale
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $key = strtolower((string) $data['form_key']);

            if (($again = self::query($b)->where('form_key', $key)->first()) !== null) {
                return $again;
            }

            self::isOn($b) || throw self::no('off');
            $input = [
                'voucher_date' => (string) $data['day'], 'party_id' => ($data['party_id'] ?? null) ?: null, 'new_party_name' => ($data['new_party_name'] ?? null) ?: null, 'new_party_mobile' => ($data['new_party_mobile'] ?? null) ?: null,
                'items' => self::items($b, $data), 'bill_discount_type' => 'amount', 'bill_discount_value' => filled($data['discount'] ?? null) ? (string) $data['discount'] : null, 'notes' => ($data['words'] ?? null) ?: null, 'override_reason' => ($data['override_reason'] ?? null) ?: null,
            ];
            // Who the buyer is does not matter for the sum.
            $total = SaleBuilder::build($b, ['party_id' => 'x', 'payments' => []] + $input)['totals']['total'];
            $ahead = $input['party_id'] !== null && $input['new_party_name'] === null && ! empty($data['use_advance']) ? min($total, self::ahead($b, $input['party_id'], true)) : 0;
            $rest = $total - $ahead;
            $paid = match ($data['pay'] ?? 'now') {
                'due' => 0, 'part' => Money::toPaisa((string) ($data['paid'] ?? '0')), default => $rest,
            };
            $paid <= $rest || throw self::no('paid', ['total' => Money::show($rest)], 'paid');
            [$sale] = SalesService::createSale($b, $input + ['payments' => $paid > 0 ? [['account_id' => ($data['account_id'] ?? null) ?: SalesBook::cashAccountId($b), 'amount' => Money::toTaka($paid)]] : []], $userId);
            $ahead > 0 && self::setAgainst($b, $sale, $ahead);
            $row = new BrickSale;
            $row->forceFill(['business_id' => $b->getKey(), 'voucher_id' => $sale->getKey(), 'form_key' => $key, 'created_by' => $userId] + array_map(fn ($v) => blank($v) ? null : Str::squish((string) $v), ['truck' => $data['truck'] ?? null, 'driver' => $data['driver'] ?? null, 'place' => $data['place'] ?? null]))->save();
            $row->setRelation('voucher', $sale);
            Audit::record('commerce.brick.sale.created', $row, summary: (string) __('brick_sales.audit.created', ['number' => $sale->number], 'bn'), business: $b);

            return $row;
        });
    }

    /** The part "বিক্রি" is on. */
    public static function isOn(Business $b): bool
    {
        return ModuleSwitch::on($b, 'M12');
    }

    /** @return Builder<BrickSale> */
    public static function query(Business $b): Builder
    {
        return BrickSale::query()->withoutGlobalScope('business')->where('brick_sales.business_id', $b->getKey());
    }

    /** One of this kiln, or 404. */
    public static function find(Business $b, string $id): BrickSale
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->with(['voucher.party', 'voucher.creator', 'voucher.reverser'])->findOrFail($id);
    }

    /** Money of a buyer that is with the kiln and set against no sale. */
    public static function ahead(Business $b, string $partyId, bool $lock = false): int
    {
        $free = array_sum(array_column(SiteSales::loose($b, $partyId, $lock), 'free'));

        return $free > 0 ? min($free, max(0, -SalesBook::receivable((string) $b->getKey(), $partyId))) : 0;
    }

    /** Buyers with money ahead, for the form. @return array<string, int> party id => paisa */
    public static function aheadOfAll(Business $b): array
    {
        $out = [];

        foreach (array_filter(SalesBook::receivables((string) $b->getKey()), fn (int $paisa) => $paisa < 0) as $party => $paisa) {
            ($free = self::ahead($b, (string) $party)) > 0 && $out[(string) $party] = $free;
        }

        return $out;
    }

    /** What of this sale was covered by money given ahead. */
    public static function covered(Voucher $sale): int
    {
        return $sale->party_id === null ? 0 : (int) (SalesBook::collectedAgainst((string) $sale->business_id, (string) $sale->party_id)[(string) $sale->getKey()] ?? 0);
    }

    /** The owner deletes the account: trucks, drivers and places of the closed kilns go, the sales stay in the books. */
    public static function forget(string $userId): void
    {
        DB::table('brick_sales')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['truck' => null, 'driver' => null, 'place' => null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ steps

    /** The lines of the bill. @param array<string, mixed> $data @return list<array<string, mixed>> @throws BrickException nothing, class, no_rate */
    private static function items(Business $b, array $data): array
    {
        $classes = Classes::all($b);
        $store = ($data['store'] ?? null) ?: (string) Stores::ensureDefault($b)->getKey();
        $thousand = (string) Unit::query()->where('key', 'thousand')->value('id');
        $out = [];

        foreach ((array) ($data['rows'] ?? []) as $id => $row) {
            if ((int) ($row['pieces'] ?? 0) <= 0) {
                continue;
            }

            /** @var BrickGood $class */
            $class = $classes->get((string) $id) ?? throw self::no('class', [], 'rows');
            filled($row['rate'] ?? null) && Money::toPaisa((string) $row['rate']) > 0 || throw self::no('no_rate', ['name' => $class->label()], 'rows.'.$id.'.rate');
            // A thousandth of a thousand is one brick, so any number of bricks fits three decimals.
            $out[] = ['item_id' => (string) $class->item_id, 'unit_id' => $thousand, 'qty' => Num::format((int) $row['pieces'], Num::QTY), 'rate' => (string) $row['rate'], 'stock_location_id' => $store];
        }

        $out === [] && throw self::no('nothing', [], 'rows');

        if (filled($data['hire'] ?? null) && Money::toPaisa((string) $data['hire']) > 0) {
            $item = HireItem::of($b);
            $out[] = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => '1', 'rate' => (string) $data['hire']];
        }

        return $out;
    }

    /** His money, the oldest first, is set against this sale. The books do not move: it was his already. */
    private static function setAgainst(Business $b, Voucher $sale, int $paisa): void
    {
        foreach (SiteSales::loose($b, (string) $sale->party_id, true) as ['voucher' => $money, 'free' => $free]) {
            if ($paisa <= 0) {
                return;
            }

            $take = min($free, $paisa);
            $meta = (array) $money->meta;
            $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $sale->getKey(), 'number' => (string) $sale->number, 'amount_paisa' => $take]];
            $money->forceFill(['meta' => $meta])->save();
            $paisa -= $take;
        }
    }

    /** @param array<string, mixed> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): BrickException
    {
        return new BrickException($reason, $values, $field, 'brick_sales');
    }
}
