<?php

namespace App\Modules\BuyerEntries\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\BuyerEntries\Models\BuyerEntryReturn;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Modules\ShopOrders\Support\OrderInvoice;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M17.06 The vouchers in the buyer's books, made with the same services as
 * their own purchase and expense pages. Works only inside BuyerBooks::run()
 * and a transaction. Added by hand (batch 13).
 *
 * The money written is exactly the order's total, to the paisa: the goods at
 * the order's rates, and the delivery charge and the seller's VAT on top as
 * charges in the cost of the goods. The buyer's own VAT is left out (the
 * seller's VAT paper decides what can be claimed, and an online order has
 * none), all of it paid from the main cash box, because these orders are
 * paid in cash at the door.
 */
final class BuyerVouchers
{
    /** @return array{0: Voucher, 1: array<string, string>} the voucher, and seller_order_line_id => voucher_line_id */
    public static function purchase(Business $business, SellerOrder $part, string $userId): array
    {
        $cash = (string) BuyerBooks::cash($business)->getKey();
        $items = new BuyerItems($business);
        $lines = [];
        $rest = (int) $part->items_paisa;
        $stocked = false;

        foreach ($part->takenLines() as $line) {
            $as = $items->for($line);
            $lines[] = ['item_id' => (string) $as['item']->getKey(), 'unit_id' => $as['unit_id'], 'qty' => Num::format($as['qty'], 3), 'rate' => Num::format($as['rate'], 4)];
            $rest -= Num::amount($as['qty'], $as['rate']);
            $stocked = $stocked || ($as['item']->track_stock && $as['item']->item_type !== 'service');
        }

        $charges = array_filter(['delivery' => (int) $part->delivery_paisa, 'vat' => (int) $part->vat_paisa, 'rest' => $rest], fn (int $paisa) => $paisa > 0);
        $seller = self::seller($business, $part);
        $voucher = PurchaseBook::purchase($business, [
            'voucher_date' => self::today(),
            'party_id' => $seller['party']?->getKey(),
            'new_party_name' => $seller['party'] === null ? $seller['name'] : null,
            'new_party_mobile' => $seller['party'] === null ? $seller['mobile'] : null,
            'supplier_memo_no' => (string) $part->number,
            'notes' => self::note('purchase_note', $part),
            'lines' => $lines,
            'charges' => array_map(fn (string $key, int $paisa) => [
                'description' => (string) __('buyer_entries.charges.'.$key, [], 'bn'), 'amount' => Money::toTaka($paisa), 'paid_from_account_id' => $cash, 'add_to_cost' => $stocked,
            ], array_keys($charges), $charges),
            'pay_mode' => 'full',
            'payments' => [['account_id' => $cash]],
            // The buyer's own VAT settings must not change what was paid.
            'own_vat' => false,
        ], $userId, ['online_order' => (string) $part->number]);

        if ((int) $voucher->total_paisa + array_sum($charges) !== (int) $part->total_paisa || (int) $voucher->paid_paisa !== (int) $voucher->total_paisa) {
            throw new \LogicException('The purchase of '.$part->number.' would differ from the order.');
        }

        $mine = $voucher->lines()->where('line_kind', VoucherLine::ITEM)->orderBy('line_no')->pluck('id')->all();

        return [$voucher, array_combine($part->takenLines()->map(fn ($l) => (string) $l->getKey())->all(), array_map('strval', $mine))];
    }

    public static function expense(Business $business, SellerOrder $part, string $userId): Voucher
    {
        return self::money($business, 'expense', (int) $part->total_paisa, $part, $userId,
            self::note('expense_note', $part, $part->takenLines()->map(fn (SellerOrderLine $l) => $l->title().' '.$l->qtyText())->implode(', ')));
    }

    /**
     * Take what went back out of the books: a purchase return for goods, and
     * money received for an expense (this module has no "expense back", so it
     * is written as other income on the day the money came).
     *
     * @return array{0: Voucher, 1: ?Voucher}
     *
     * @throws BuyerEntryException
     */
    public static function back(Business $business, BuyerEntry $entry, BuyerEntryReturn $return, SellerOrder $part, string $userId): array
    {
        $voucher = $entry->voucher;

        if ($voucher === null || ! $voucher->isPosted()) {
            throw new BuyerEntryException('changed_by_hand');
        }

        if ($entry->kind === BuyerEntry::EXPENSE) {
            if ($return->amount_paisa < 1) {
                throw new BuyerEntryException('no_money_back');
            }

            return [self::money($business, 'income', (int) $return->amount_paisa, $part, $userId, self::note('refund_note', $part)), null];
        }

        if (! Access::allows('core.purchase.return.create')) {
            throw new BuyerEntryException('no_right', ['business' => $business->name]);
        }

        $bought = $voucher->lines()->where('line_kind', VoucherLine::ITEM)->get()->keyBy(fn ($l) => (string) $l->getKey());
        $lines = [];

        foreach ($part->lines as $line) {
            $qty = (int) ($return->lines[(string) $line->getKey()]['qty'] ?? 0);
            $mine = $bought->get((string) ($entry->line_map[(string) $line->getKey()] ?? ''));

            if ($qty < 1 || $mine === null) {
                continue;
            }

            // The purchase may be written in the base unit (BuyerItems): the return goes in the same.
            $lines[(string) $mine->getKey()] = ['qty' => Num::format((string) $mine->unit_id === (string) $line->unit_id
                ? $qty : Num::toBase($qty, Num::parse((string) $line->factor, Num::FACTOR)), 3)];
        }

        if ($lines === []) {
            throw new BuyerEntryException('changed_by_hand');
        }

        $back = PurchaseBook::purchaseReturn($business, $voucher, [
            'voucher_date' => self::today(),
            'lines' => $lines,
            'settle_due' => '0',
            'refund_account_id' => (string) BuyerBooks::cash($business)->getKey(),
            'reason' => self::note('return_note', $part),
        ], $userId);

        // The seller may give back more than the goods (VAT, delivery) or less: the cash box must show what came.
        $more = (int) $return->amount_paisa - (int) $back->total_paisa;
        $extra = $more === 0 ? null : self::money($business, $more > 0 ? 'income' : 'expense', abs($more), $part, $userId, self::note($more > 0 ? 'refund_more_note' : 'refund_less_note', $part));

        return [$back, $extra];
    }

    /** One income or expense voucher in cash. */
    private static function money(Business $business, string $type, int $paisa, SellerOrder $part, string $userId, string $note): Voucher
    {
        if (! Access::allows('core.ledger.'.$type.'.create')) {
            throw new BuyerEntryException('no_right', ['business' => $business->name]);
        }

        return CategoryVouchers::record($business, $type, [
            'voucher_date' => self::today(),
            'receipt_no' => (string) $part->number,
            'notes' => $note,
            'lines' => [['account_id' => BuyerBooks::heading($business, $type, $type === 'expense' ? 'expense_accounts' : 'refund_accounts')->getKey(), 'amount_paisa' => $paisa]],
            'payments' => [['account_id' => BuyerBooks::cash($business)->getKey(), 'amount_paisa' => $paisa]],
        ], $userId);
    }

    /**
     * The seller among the buyer's parties: the one used last time, else the
     * same mobile (only one the seller shows to buyers), else the same name.
     *
     * @return array{party: ?Party, name: string, mobile: ?string}
     */
    private static function seller(Business $business, SellerOrder $part): array
    {
        $shown = OrderInvoice::seller($part->business);
        $mobile = BanglaInput::mobile($shown['phone']);
        $mobile = preg_match('/^\+8801[3-9]\d{8}$/', (string) $mobile) ? $mobile : null;
        $parties = Party::query()->where('status', Party::ACTIVE);

        $last = DB::table('buyer_entries as e')->join('seller_orders as o', 'o.id', '=', 'e.seller_order_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('e.buyer_business_id', $business->getKey())->where('e.kind', BuyerEntry::PURCHASE)->where('o.business_id', $part->business_id)
            ->whereNotNull('v.party_id')->orderByDesc('e.written_at')->value('v.party_id');
        $party = $last === null ? null : (clone $parties)->find($last);
        $party ??= $mobile === null ? null : (clone $parties)->where('mobile', $mobile)->first();
        $name = mb_substr(trim($shown['name']), 0, 100);
        $party ??= (clone $parties)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($mobile, fn ($q) => $q->whereNull('mobile'))->first();

        return ['party' => $party, 'name' => $name, 'mobile' => $mobile];
    }

    private static function note(string $key, SellerOrder $part, string $items = ''): string
    {
        return mb_substr((string) __('buyer_entries.notes.'.$key, [
            'number' => $part->number, 'seller' => OrderInvoice::seller($part->business)['name'], 'items' => $items,
        ], 'bn'), 0, $key === 'return_note' ? 200 : 500);
    }

    private static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
