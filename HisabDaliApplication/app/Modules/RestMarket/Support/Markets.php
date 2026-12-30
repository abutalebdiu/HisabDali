<?php

namespace App\Modules\RestMarket\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\EventCosts\Support\EventCostException;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\RestMarket\Models\RestMarket;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M82.04 The only writer of rest_markets. One form of the morning writes, all
 * of it or nothing:
 *
 *  - what goes into the stock: one ordinary purchase (PurchaseBook, M11's own
 *    type and writer). The sum of a row is what was paid for it and is kept to
 *    the paisa; the rate is only worked out from it. What was paid at the
 *    market holds whatever VAT there was, so the settings of VAT do not touch
 *    it (own_vat false).
 *  - what is not kept in the stock (spices, leaves, odds and ends): one
 *    expense on 5130 of this chart (5290 where the owner has put 5130 away).
 *
 * A restaurant has M11 off by itself. Nothing in the books asks for M11: the
 * purchase, its supplier and what he is owed work without it, and this module
 * asks for M82 and its own permission only. Paid is counted for the small
 * things first, so that what is owed stands on the purchase, where the
 * payments to suppliers find it.
 *
 * The two vouchers live and die together: taken back here or on the page of
 * either of them, the other goes too (MarketKeeper); put right on its own
 * page, the new one takes the place of the old. Added by hand (batch 46).
 */
final class Markets
{
    /** Heading of what is not kept in the stock, and where it goes when that one is put away. */
    public const LOOSE = ['5130', '5290'];

    /**
     * @param  array<string, mixed>  $data  day, form_key, goods: rows of name (or item_id), qty as typed, unit_id, paisa, new (a thing the house did not have); loose: rows of words, paisa;
     *                                      paid_paisa (null = all of it), account_id, party_id or who, bought_by, note, buy (rows of the list that are done with)
     *
     * @throws MarketException|VoucherException
     */
    public static function write(Business $b, array $data, string $userId): RestMarket
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $key = strtolower((string) $data['form_key']);

            if ($sent = self::query($b)->where('form_key', $key)->first()) {
                return $sent;
            }

            [$goods, $fresh] = self::goods($b, (array) ($data['goods'] ?? []), (string) $data['day']);
            $loose = self::loose((array) ($data['loose'] ?? []));
            $goods === [] && $loose === [] && throw new MarketException('empty', [], 'goods');
            $stock = (int) array_sum(array_column($goods, 'amount_paisa'));
            $small = (int) array_sum(array_column($loose, 'paisa'));
            $total = $stock + $small;
            $paid = ($data['paid_paisa'] ?? null) === null ? $total : (int) $data['paid_paisa'];
            $paid <= $total || throw new MarketException('paid_more', ['total' => Money::show($total)], 'paid_now');
            $account = (string) ($data['account_id'] ?? '');
            $paid === 0 || array_key_exists($account, MoneyAccounts::options()) || throw new MarketException('paid_from', [], 'account_id');
            $party = self::seller($b, $data, $paid < $total);
            $forSmall = min($paid, $small);

            $purchase = $goods === [] ? null : PurchaseBook::purchase($b, [
                'voucher_date' => (string) $data['day'], 'party_id' => $party?->getKey(), 'lines' => $goods, 'own_vat' => false, 'pay_mode' => 'part',
                'payments' => $paid > $forSmall ? [['account_id' => $account, 'amount' => Money::toTaka($paid - $forSmall)]] : [], 'notes' => $data['note'] ?? null,
            ], $userId);
            $expense = $loose === [] ? null : CategoryVouchers::record($b, 'expense', [
                'voucher_date' => (string) $data['day'], 'party_id' => $party?->getKey(), 'notes' => $data['note'] ?? null,
                'lines' => array_map(fn (array $l) => ['account_id' => $l['account'], 'amount_paisa' => $l['paisa'], 'description' => $l['words']], array_map(fn (array $l) => $l + ['account' => self::heading($b)], $loose)),
                'payments' => $forSmall > 0 ? [['account_id' => $account, 'amount_paisa' => $forSmall]] : [],
            ], $userId);

            $row = new RestMarket;
            $row->forceFill([
                'business_id' => $b->getKey(), 'day' => $data['day'], 'seller' => $party === null ? self::words($data['who'] ?? null, 100) : null, 'bought_by' => self::words($data['bought_by'] ?? null, 60), 'note' => self::words($data['note'] ?? null, 200),
                'purchase_id' => $purchase?->getKey(), 'expense_id' => $expense?->getKey(), 'form_key' => $key, 'created_by' => $userId,
            ])->save();
            BuyRows::done($b, (array) ($data['buy'] ?? []));
            Audit::record('service.restaurant.market.created', $row, summary: (string) __('rest_market.audit.created', ['n' => count($goods) + count($loose), 'numbers' => implode(', ', array_filter([$purchase?->number, $expense?->number]))], 'bn'), meta: array_filter(['new_items' => $fresh]), business: $b);

            return $row->setRelation('purchase', $purchase)->setRelation('expense', $expense);
        });
    }

    /** The whole market is taken back, goods and money. @throws MarketException not_yours|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(RestMarket $row, string $reason, string $userId): void
    {
        self::mayUndo($row) || throw new MarketException('not_yours', [], 'reason');
        Vouchers::reverse($row->purchase ?? $row->expense, $reason, $userId);
        $row->unsetRelation('purchase')->unsetRelation('expense');
    }

    public static function mayUndo(RestMarket $row): bool
    {
        return $row->stands() && Access::allows('service.restaurant.market.record') && (! VoucherAccess::ownerOnlyReverse() || VoucherAccess::isOwner());
    }

    /** @return Builder<RestMarket> */
    public static function query(Business $b): Builder
    {
        return RestMarket::query()->withoutGlobalScope('business')->where('rest_markets.business_id', $b->getKey());
    }

    /** One of this house, or 404. */
    public static function find(Business $b, string $id): RestMarket
    {
        return (Str::isUuid($id) ? self::query($b)->with(['purchase', 'expense'])->find($id) : null) ?? abort(404);
    }

    /** Market of these days in paisa, paid or owed: for the close of the day. */
    public static function sum(Business $b, string $from, string $to): int
    {
        return (int) DB::table('rest_markets as m')->join('vouchers as v', fn ($j) => $j->on('v.id', '=', 'm.purchase_id')->orOn('v.id', '=', 'm.expense_id'))->where('m.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->whereBetween('v.voucher_date', [$from, $to])->sum('v.total_paisa');
    }

    // ------------------------------------------------------------------ steps

    /** Rows with their item, unit, rate and exact sum, for PurchaseBook. @param array<int, array<string, mixed>> $rows @return array{0: list<array<string, mixed>>, 1: list<string>} lines, names of new things */
    private static function goods(Business $b, array $rows, string $day): array
    {
        $rows = array_filter($rows, fn (array $r) => filled($r['name'] ?? null) || filled($r['item_id'] ?? null) || filled($r['qty'] ?? null) || (int) ($r['paisa'] ?? 0) > 0);
        count($rows) > min((int) MarketSettings::get('rows_max'), (int) PurchaseSettings::get('max_lines') - 2) && throw new MarketException('too_many', [], 'goods');

        if ($rows === []) {
            return [[], []];
        }

        $things = Things::all($b);
        $units = Things::units($things);
        $byName = $things->reverse()->keyBy(fn (Item $i) => Item::normalizeName($i->name)); // the first of two with one name
        $lines = $fresh = [];

        foreach ($rows as $n => $r) {
            $name = Str::squish((string) ($r['name'] ?? ''));
            $item = filled($r['item_id'] ?? null) ? $things->firstWhere('id', strtolower((string) $r['item_id'])) : $byName->get(Item::normalizeName($name));
            $name === '' && $item === null && throw new MarketException('name', [], "goods.$n.name");
            [$qty, $said] = Things::read((string) ($r['qty'] ?? ''), $units) ?? throw new MarketException('qty', ['name' => $name ?: $item->name], "goods.$n.qty");
            $unit = $said ?? (filled($r['unit_id'] ?? null) ? strtolower((string) $r['unit_id']) : null);
            (int) ($r['paisa'] ?? 0) > 0 || throw new MarketException('sum', ['name' => $name ?: $item->name], "goods.$n.sum");

            if ($item === null) {
                empty($r['new']) && throw new MarketException('unknown', ['name' => $name], "goods.$n.name");
                $of = $units->first(fn (Unit $u) => (string) $u->getKey() === $unit) ?? throw new MarketException('unit_needed', ['name' => $name], "goods.$n.unit_id");
                $item = Things::add(mb_substr($name, 0, 100), $of);
                $byName->put(Item::normalizeName($name), $item);
                $fresh[] = $item->name;
            }

            $unit ??= (string) $item->base_unit_id;
            $factor = ItemUnits::factor($item, $b, $unit, $day) ?? throw new MarketException('unit', ['name' => $item->name], "goods.$n.unit_id");
            $milli = Num::parse($qty, Num::QTY);
            Num::toBase($milli, $factor) > 0 || throw new MarketException('too_little', ['name' => $item->name], "goods.$n.qty");
            // The rate is for the eye; the sum is what was paid.
            $lines[] = ['item_id' => (string) $item->getKey(), 'qty' => $qty, 'unit_id' => $unit, 'rate' => Num::format(max(1, Num::mulDiv((int) $r['paisa'] * 100, 1000, $milli)), 4), 'amount_paisa' => (int) $r['paisa']];
        }

        return [$lines, $fresh];
    }

    /** @param array<int, array<string, mixed>> $rows @return list<array{words: string, paisa: int}> */
    private static function loose(array $rows): array
    {
        $lines = [];

        foreach ($rows as $n => $r) {
            $words = self::words($r['words'] ?? null, 100);
            $paisa = (int) ($r['paisa'] ?? 0);

            if ($words === null && $paisa <= 0) {
                continue;
            }

            $paisa > 0 || throw new MarketException('sum', ['name' => $words], "loose.$n.sum");
            $lines[] = ['words' => $words ?? (string) __('rest_market.loose.word', [], 'bn'), 'paisa' => $paisa];
        }

        return $lines;
    }

    /** The heading of small things of this chart. @throws MarketException heading */
    private static function heading(Business $b): string
    {
        $have = Account::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('code', self::LOOSE)->where('is_category', true)->where('is_hidden', false)->pluck('id', 'code');

        return (string) ($have[self::LOOSE[0]] ?? $have[self::LOOSE[1]] ?? throw new MarketException('heading', [], 'loose'));
    }

    /** A supplier who is picked; a name that was typed becomes one only when something is owed to him. @param array<string, mixed> $data @throws MarketException */
    private static function seller(Business $b, array $data, bool $owed): ?Party
    {
        if (blank($data['party_id'] ?? null) && ! $owed) {
            return null;
        }

        try {
            return Costs::supplier($b, $data) ?? throw new MarketException('owed_whom', [], 'who');
        } catch (EventCostException) {
            throw new MarketException('supplier', [], 'party_id');
        }
    }

    private static function words(mixed $said, int $max): ?string
    {
        $said = Str::squish((string) $said);

        return $said === '' ? null : mb_substr($said, 0, $max);
    }
}
