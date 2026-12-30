<?php

namespace App\Modules\FarmerCredits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\FarmerCredits\Models\FarmerBatch;
use App\Modules\FarmerCredits\Models\FarmerBatchSale;
use App\Modules\FarmerCredits\Models\FarmerFarm;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\PriceChanges\Models\PriceChangeLine;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M60.02 Goods on credit for a batch, and the only writer of
 * farmer_batch_sales. The sale is an ordinary one (SalesService::createSale):
 * stock, lots, expiry and the credit limit are looked after there. A sale of
 * the counter can be put to a batch afterwards; it is for one batch only
 * (unique voucher_id), so its due stands once. A sale taken back drops out
 * by itself, since only posted vouchers count. Added by hand (batch 36).
 */
final class CreditSales
{
    /**
     * $data: form_key, done_on, lines (list of what "item:unit", qty, rate or null for the usual price), carriage and paid (taka,
     * strings), payment_account_id, note, override_reason.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FarmerException lines, price, account and SalesException, those of Stock, Lots and Vouchers
     */
    public static function give(Business $b, FarmerBatch $batch, array $data, ?string $userId): Voucher
    {
        return DB::transaction(function () use ($b, $batch, $data, $userId) {
            FarmerBatch::query()->withoutGlobalScope('business')->whereKey($batch->getKey())->lockForUpdate()->firstOrFail()->closed_on === null || throw new FarmerException('closed', [], 'batch_id');
            $again = FarmerBatchSale::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again->voucher;
            }

            StockAccounts::ensureBooks($b);
            $paid = Money::toPaisa((string) (($data['paid'] ?? null) ?: '0'));
            $carriage = Money::toPaisa((string) (($data['carriage'] ?? null) ?: '0'));
            $account = ($data['payment_account_id'] ?? null) ?: null;

            if ($paid + $carriage > 0 && $account === null) {
                throw new FarmerException('account', [], 'payment_account_id');
            }

            [$sale] = SalesService::createSale($b, [
                'voucher_date' => $data['done_on'], 'party_id' => (string) $batch->farm->party_id, 'items' => self::items($b, $data['lines']), 'notes' => ($data['note'] ?? null) ?: null, 'override_reason' => ($data['override_reason'] ?? null) ?: null, 'expired_note' => \App\Modules\ExpiryWatch\Support\Knowingly::note($data),
                'payments' => $paid > 0 ? [['account_id' => $account, 'amount' => (string) $data['paid']]] : [],
                // The shop's own cost of bringing it, not something the farmer owes.
                'charges' => $carriage > 0 ? [['account_id' => SalesBook::accountId((string) $b->getKey(), LivestockBooksSettings::account($b, 'transport')), 'paid_from_account_id' => $account, 'amount' => (string) $data['carriage'], 'description' => (string) __('farmer_credits.give.fields.carriage', [], 'bn')]] : [],
            ], $userId);
            self::link($b, $batch, $sale, $userId, (string) $data['form_key']);

            return $sale;
        });
    }

    /**
     * Sales of the counter are put to a batch.
     *
     * @param  list<string>  $voucherIds
     *
     * @throws FarmerException sales
     */
    public static function tie(Business $b, FarmerBatch $batch, array $voucherIds, ?string $userId): int
    {
        return DB::transaction(function () use ($b, $batch, $voucherIds, $userId) {
            // The farmer first: two people putting the same sale to two batches wait for each other.
            FarmerFarm::query()->withoutGlobalScope('business')->whereKey($batch->farmer_farm_id)->lockForUpdate()->first();
            FarmerBatch::query()->withoutGlobalScope('business')->whereKey($batch->getKey())->lockForUpdate()->firstOrFail()->closed_on === null || throw new FarmerException('closed', [], 'sales');
            $free = self::untied($b, $batch->farm)->whereIn('id', $voucherIds);

            if ($free->isEmpty() || $free->count() !== count(array_unique($voucherIds))) {
                throw new FarmerException('sales', [], 'sales');
            }

            $free->each(fn (Voucher $v) => self::link($b, $batch, $v, $userId, null));

            return $free->count();
        });
    }

    /** Off the batch again; the sale itself stays as it is. */
    public static function untie(FarmerBatch $batch, string $voucherId): void
    {
        $row = FarmerBatchSale::query()->withoutGlobalScope('business')->where('farmer_batch_id', $batch->getKey())->where('voucher_id', $voucherId)->first() ?? abort(404);
        $row->delete();
        Audit::record('commerce.feed_shop.batch.untied', $batch, summary: (string) __('farmer_credits.audit.untied', ['batch' => $batch->name], 'bn'), meta: ['voucher_id' => $voucherId], business: (string) $batch->business_id);
    }

    /** Sales on credit to this farmer that are for no batch yet, the newest first. @return Collection<int, Voucher> */
    public static function untied(Business $b, FarmerFarm $farm): Collection
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'sale')->where('party_id', $farm->party_id)->where('status', Voucher::POSTED)->where('due_paisa', '>', 0)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('farmer_batch_sales as s')->whereColumn('s.voucher_id', 'vouchers.id'))
            ->orderByDesc('voucher_date')->orderByDesc('created_at')->limit((int) FarmerSettings::get('untied_max'))->get();
    }

    /**
     * What can be sold, each with its own unit and its bag: "item:unit" => name and the usual price in taka.
     *
     * @return array<string, array{name: string, rate: string}>
     */
    public static function choices(Business $b): array
    {
        $out = [];
        $en = app()->getLocale() === 'en';
        // What the packet says about selling meat, milk or eggs afterwards: the seller sees it beside the name (M60.01).
        $after = FeedGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereNotNull('after_days')->pluck('after_days', 'item_id');

        $lines = PriceNow::lines($b); // batch 51: the price as typed for a sack

        foreach (self::sellable($b)->with(['baseUnit', 'packUnit'])->orderBy('name')->limit((int) FarmerSettings::get('choices_max'))->get() as $item) {
            $say = isset($after[$item->getKey()]) ? ' · '.$after[$item->getKey()] : '';
            if ($item->pack_unit_id && $item->pack_factor && $item->packUnit) {
                $out[$item->getKey().':'.$item->pack_unit_id] = ['name' => $item->name.', '.($en ? $item->packUnit->name_en : $item->packUnit->name_bn).' ('.Display::quantity($item->pack_factor).' '.$item->unitSymbol().')'.$say, 'rate' => self::usualRate($item, (string) $item->pack_unit_id, $lines->get((string) $item->getKey()))];
            }
            if ($item->baseUnit) {
                $out[$item->getKey().':'.$item->base_unit_id] = ['name' => $item->name.', '.($en ? $item->baseUnit->name_en : $item->baseUnit->name_bn).$say, 'rate' => self::usualRate($item, (string) $item->base_unit_id, $lines->get((string) $item->getKey()))];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ steps

    private static function link(Business $b, FarmerBatch $batch, Voucher $sale, ?string $userId, ?string $key): void
    {
        (new FarmerBatchSale)->forceFill(['business_id' => $b->getKey(), 'farmer_batch_id' => $batch->getKey(), 'voucher_id' => $sale->getKey(), 'form_key' => $key, 'created_by' => $userId])->save();
        Audit::record('commerce.feed_shop.batch.sale', $batch, summary: (string) __('farmer_credits.audit.sale', ['number' => $sale->number, 'batch' => $batch->name], 'bn'), meta: ['voucher' => $sale->number], business: $b);
    }

    /** The lines as SaleBuilder takes them. @param list<array<string, mixed>> $lines @return list<array<string, mixed>> */
    private static function items(Business $b, array $lines): array
    {
        $store = (string) Stores::ensureDefault($b)->getKey();
        $out = [];

        foreach ($lines as $i => $line) {
            [$itemId, $unitId] = array_pad(explode(':', (string) $line['what'], 2), 2, '');
            $item = Str::isUuid($itemId) ? self::sellable($b)->find($itemId) : null;

            if ($item === null || ! in_array($unitId, array_filter([(string) $item->base_unit_id, (string) $item->pack_unit_id]), true)) {
                throw new FarmerException('goods', [], 'lines.'.$i.'.what');
            }

            $rate = filled($line['rate'] ?? null) ? (string) $line['rate'] : self::usualRate($item, $unitId, PriceNow::lines($b, [$itemId])->get($itemId));
            $rate === '' && throw new FarmerException('price', ['name' => $item->name], 'lines.'.$i.'.rate');
            $out[] = ['item_id' => $itemId, 'unit_id' => $unitId, 'qty' => (string) $line['qty'], 'rate' => $rate, 'stock_location_id' => $store];
        }

        return $out === [] ? throw new FarmerException('lines', [], 'lines') : $out;
    }

    private static function sellable(Business $b): Builder
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE);
    }

    /** The shop's price of one unit in taka; "" when the item has none. */
    private static function usualRate(Item $item, string $unitId, ?PriceChangeLine $line): string
    {
        $pack = $unitId === (string) $item->pack_unit_id && $unitId !== (string) $item->base_unit_id;
        $paisa = $item->sell_price === null ? null : PriceNow::sell($item, $pack ? Num::parse((string) $item->pack_factor, Num::FACTOR) : 1000000, $line);

        return $paisa === null || $paisa <= 0 ? '' : Money::toTaka($paisa);
    }
}
