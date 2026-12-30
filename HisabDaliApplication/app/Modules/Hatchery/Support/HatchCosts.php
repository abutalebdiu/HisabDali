<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Hatchery\Models\HatchBrood;
use App\Modules\Hatchery\Models\HatchCost;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.05 The only writer of hatch_costs: what was used, and from whom it came.
 *
 *  - stock   out of the own store: voucher hatch_use (HU), Dr 5981 or 5982
 *  - bought  bought and used at once, paid or owed: an ordinary expense
 *  - words   only what it was and where it came from, no money
 *
 * The money stands on the operation of the round; what is for the brood fish
 * stands on their pond (asset) when they have one. The voucher goes back only
 * with its line (HatchKeeper). Lock order: the business, the round or the
 * group, then stock and books. Added by hand (batch 47).
 */
final class HatchCosts
{
    /**
     * $data: form_key, kind, source, name, day, note, from_whom;
     *  stock   item_id, store_id, qty (in the base unit)
     *  bought  cost_paisa, pay (now|due), payment_account_id, party_id or party_name, qty, unit (words)
     *  words   qty, unit
     *
     * @param  array<string, mixed>  $data
     *
     * @throws HatchException run_gone, name, item, store, qty, cost, due_party, account, day_ahead, day_before
     */
    public static function write(HatchRun|HatchBrood $of, array $data, ?string $userId): HatchCost
    {
        in_array($data['kind'], HatchCost::KINDS, true) && in_array($data['source'], HatchCost::SOURCES, true) || throw new \InvalidArgumentException('No such cost');

        return DB::transaction(function () use ($of, $data, $userId) {
            $run = $of instanceof HatchRun ? Rounds::lock($of) : null;
            $brood = $of instanceof HatchBrood ? Broods::lock($of) : null;
            $business = Business::query()->findOrFail(($run ?? $brood)->business_id);
            $again = HatchCost::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $run?->state === HatchRun::CANCELLED && throw new HatchException('run_gone');
            $data['day'] = HatchSettings::day((string) $data['day'], $brood?->since->toDateString());
            $source = (string) $data['source'];
            $item = $source === HatchCost::STOCK ? self::item($business, $data) : null;
            $name = HatchPlaces::words($data['name'] ?? null, 120) ?? $item?->name ?? ($source === HatchCost::BOUGHT ? (string) __('hatchery.kinds.'.$data['kind'], [], 'bn') : throw new HatchException('name', [], 'name'));
            $dims = array_filter(['operation_id' => $run?->operation_id, 'asset_id' => $brood?->pond?->asset_id]);
            $note = mb_substr((string) __('hatchery.cost_note', ['what' => $name, 'who' => $run?->label() ?? __('hatchery.brood_of', ['species' => $brood->species], 'bn')], 'bn'), 0, 300);
            $voucher = match ($source) {
                HatchCost::STOCK => self::used($business, $item, $data, $dims, $note, $userId), HatchCost::BOUGHT => self::bought($business, $name, $data, $dims, $note, $userId), default => null
            };
            $cost = new HatchCost;
            $cost->forceFill([
                'business_id' => $business->getKey(), 'hatch_run_id' => $run?->getKey(), 'hatch_brood_id' => $brood?->getKey(), 'kind' => $data['kind'], 'source' => $source, 'name' => mb_substr($name, 0, 120), 'day' => $data['day'], 'item_id' => $item?->getKey(),
                'qty' => ($data['qty'] ?? null) ?: null, 'unit' => $item !== null ? StockPick::unitOf((string) $item->getKey()) : HatchPlaces::words($data['unit'] ?? null, 20),
                // What goods of the own store cost is what the stock says.
                'cost_paisa' => $source === HatchCost::STOCK ? (int) collect($voucher->getRelation('movements'))->sum(fn ($m) => abs((int) $m->total_cost_paisa)) : ($voucher === null ? null : (int) $voucher->total_paisa),
                'party_id' => $voucher?->party_id, 'from_whom' => HatchPlaces::words($data['from_whom'] ?? null, 120), 'voucher_id' => $voucher?->getKey(), 'note' => HatchPlaces::words($data['note'] ?? null, 200), 'form_key' => $data['form_key'], 'created_by' => $userId,
            ])->save();
            Audit::record('agri.fishery.hatchery.cost.created', $cost, summary: (string) __('hatchery.audit.cost', ['what' => $name, 'who' => $run?->operation?->code ?? $brood->species], 'bn'), meta: array_filter(['voucher' => $voucher?->number]), business: $business);

            return $cost;
        });
    }

    /** Written wrongly: stock and money go back with it. @throws HatchException undone */
    public static function undo(HatchCost $given, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            $given->run !== null ? Rounds::lock($given->run) : Broods::lock($given->brood);
            $cost = HatchCost::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $cost->isUndone() && throw new HatchException('undone', [], 'reason');
            // First the mark: HatchKeeper lets the voucher go only of a line that is undone.
            $cost->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 300)])->save();
            $voucher = $cost->voucher;
            $voucher !== null && $voucher->status === Voucher::POSTED && Vouchers::reverse($voucher, $reason, $userId);
            Audit::record('agri.fishery.hatchery.cost.undone', $cost, summary: (string) __('hatchery.audit.cost_undone', ['what' => $cost->name, 'reason' => $reason], 'bn'), business: (string) $cost->business_id);
        });
    }

    /** One of this farm, or 404. */
    public static function find(Business $business, mixed $id): HatchCost
    {
        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return HatchCost::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['run.operation', 'brood.pond.asset', 'voucher'])->findOrFail($id);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @throws HatchException item */
    private static function item(Business $business, array $data): Item
    {
        $item = Str::isUuid((string) ($data['item_id'] ?? '')) ? Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['item_id']) : null;

        return $item !== null && $item->item_type !== 'service' && $item->track_stock ? $item : throw new HatchException('item', [], 'item_id');
    }

    /** @param array<string, mixed> $data @param array<string, string> $dims @throws HatchException store, qty */
    private static function used(Business $business, Item $item, array $data, array $dims, string $note, ?string $userId): Voucher
    {
        $store = blank($data['store_id'] ?? null) ? Stores::ensureDefault($business) : ((Str::isUuid($data['store_id']) ? StockLocation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->find($data['store_id']) : null) ?? throw new HatchException('store', [], 'store_id'));
        $size = Num::parse((string) ($data['qty'] ?? '0'), Num::QTY);
        $size > 0 || throw new HatchException('qty', [], 'qty');
        StockAccounts::ensureBooks($business);
        $code = HatchSettings::heading((string) $data['kind']);
        SystemAccounts::ensure($business, $code);
        $cost = OutCosts::preview($business, [['item_id' => (string) $item->getKey(), 'qty_base' => $size]])[0];

        return Vouchers::create($business, 'hatch_use', ['voucher_date' => $data['day'], 'notes' => $note] + $dims, [[
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $item->getKey(), 'stock_location_id' => (string) $store->getKey(), 'qty' => Num::format($size, Num::QTY), 'unit_id' => $item->base_unit_id, 'factor' => Num::format(Num::parse('1', Num::FACTOR), Num::FACTOR), 'qty_base' => Num::format($size, Num::QTY),
            'amount_paisa' => $cost, 'rate_paisa' => OutCosts::rate($cost, $size), 'meta' => ['expense_code' => $code, 'confirm_expired' => true],
        ] + $dims], $userId);
    }

    /** @param array<string, mixed> $data @param array<string, string> $dims @throws HatchException cost, due_party, account */
    private static function bought(Business $business, string $name, array $data, array $dims, string $note, ?string $userId): Voucher
    {
        $cost = (int) ($data['cost_paisa'] ?? 0);
        $cost > 0 || throw new HatchException('cost', [], 'cost');
        $due = ($data['pay'] ?? 'now') === 'due';
        $party = Trades::party($business, LivestockTrade::BUY, $data);
        $due && $party === null && throw new HatchException('due_party', [], 'party_id');
        ! $due && blank($data['payment_account_id'] ?? null) && throw new HatchException('account', [], 'payment_account_id');
        $voucher = CategoryVouchers::record($business, 'expense', $dims + [
            'voucher_date' => $data['day'], 'party_id' => $party, 'notes' => $note, 'lines' => [['account_id' => (string) SystemAccounts::ensure($business, HatchSettings::heading((string) $data['kind']))->getKey(), 'amount_paisa' => $cost, 'description' => mb_substr($name, 0, 200)]],
            'payments' => $due ? [] : [['account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $cost]],
        ], $userId);
        $due && CategoryVouchers::giveRole((string) $party, Suppliers::ROLE);

        return $voucher;
    }
}
