<?php

namespace App\Modules\PaddyBuys\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\MillRuns\Models\MillGood;
use App\Modules\MillRuns\Support\Kilos;
use App\Modules\MillRuns\Support\MillException;
use App\Modules\MillRuns\Support\MillGoods;
use App\Modules\MillRuns\Support\MillSettings;
use App\Modules\PaddyBuys\Models\PaddyBuy;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\PurchaseMath;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M61.01 Buying paddy from a farmer or a bepari. One form writes one common
 * purchase (PurchaseBook: money, dues, stock) and beside it one row of
 * paddy_buys with the weighing. The only writer of paddy_buys.
 *
 *  - What is paid for, and what goes into the store, is the weight less what
 *    was taken off for wet and dirt.
 *  - Carriage and labour are costs of the paddy (charges added to its cost).
 *  - Nothing here says whether a purchase stands: that is read from its
 *    voucher, so taking it back or mending it on the common page is seen here
 *    at once. A purchase of paddy made on the common page is in the list too,
 *    without a weighing.
 *
 * Added by hand (batch 37).
 */
final class PaddyBuys
{
    public const OFF = ['maund', 'kg'];

    /**
     * $data: form_key, day, item_id, store_id, sacks, gross and off (thousandths
     * of a kilo), off_how (maund: off is of each maund), maund_price_paisa,
     * carriage_paisa, labour_paisa, moisture, party_id or party_name, pay
     * (full|part|none), paid_paisa, account_id, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws MillException good, off, paid, party; and those of the voucher engine
     */
    public static function write(Business $b, array $data, ?string $userId): PaddyBuy
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $again = self::query($b)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $item = MillGoods::need($b, $data['item_id'], MillGood::PADDY, 'item_id')->item;
            $maund = Kilos::maund($b, $item, (string) $data['day']);
            $gross = (int) $data['gross'];
            $off = self::off($gross, (int) ($data['off'] ?? 0), (string) ($data['off_how'] ?? 'kg'), $maund);

            if ($off >= $gross) {
                throw new MillException('off', [], 'off');
            }

            $line = self::line($b, $item, (string) $data['day'], $gross - $off, $maund, (int) $data['maund_price_paisa']);
            $total = PurchaseMath::amount(Num::parse($line['qty'], Num::QTY), Num::parse($line['rate'], Num::RATE));
            $pay = (string) ($data['pay'] ?? 'full');
            $named = filled($data['party_id'] ?? null) || filled($data['party_name'] ?? null);

            if ($pay === 'part' && (int) ($data['paid_paisa'] ?? 0) > $total) {
                throw new MillException('paid', ['total' => Money::show($total)], 'paid');
            }
            if (! $named && ($pay === 'none' || ($pay === 'part' && (int) ($data['paid_paisa'] ?? 0) < $total))) {
                throw new MillException('party', [], 'party_id');
            }

            $charges = [];

            foreach (['carriage', 'labour'] as $k) {
                if ((int) ($data[$k.'_paisa'] ?? 0) > 0) {
                    $charges[] = ['description' => (string) __('paddy_buys.charges.'.$k, [], 'bn'), 'amount' => Money::toTaka((int) $data[$k.'_paisa']), 'paid_from_account_id' => $data['account_id'], 'add_to_cost' => true];
                }
            }

            $voucher = PurchaseBook::purchase($b, [
                'voucher_date' => $data['day'], 'party_id' => ($data['party_id'] ?? null) ?: null, 'new_party_name' => blank($data['party_id'] ?? null) ? ($data['party_name'] ?? null) : null, 'store_id' => ($data['store_id'] ?? null) ?: null,
                'lines' => [$line], 'charges' => $charges, 'pay_mode' => $pay, 'payments' => match ($pay) {
                    'full' => [['account_id' => $data['account_id']]], 'part' => [['account_id' => $data['account_id'], 'amount' => Money::toTaka((int) ($data['paid_paisa'] ?? 0))]], default => [],
                }, 'notes' => ($data['note'] ?? null) ?: null,
            ], $userId);
            $row = new PaddyBuy;
            $row->forceFill([
                'business_id' => $b->getKey(), 'voucher_id' => $voucher->getKey(), 'item_id' => $item->getKey(), 'sacks' => ($data['sacks'] ?? null) ?: null, 'gross_kg' => Num::format($gross, Num::QTY), 'off_kg' => Num::format($off, Num::QTY),
                'off_per_maund' => $off > 0 && ($data['off_how'] ?? '') === 'maund' ? Num::format((int) $data['off'], Num::QTY) : null, 'maund_kg' => Num::format($maund, Num::QTY), 'maund_price_paisa' => (int) $data['maund_price_paisa'],
                'moisture' => ($data['moisture'] ?? null) ?: null, 'form_key' => $data['form_key'], 'created_by' => $userId,
            ])->save();
            Audit::record('agri.rice_mill.paddy_buy.created', $row, summary: (string) __('paddy_buys.audit.created', ['number' => $voucher->number, 'kg' => Kilos::plain($gross - $off)], 'bn'), business: $b);

            return $row->setRelation('voucher', $voucher)->setRelation('item', $item);
        });
    }

    /** Kilos taken off: told at once, or so many of each maund on the scale. All in thousandths of a kilo. */
    public static function off(int $gross, int $off, string $how, int $maund): int
    {
        return $how === 'maund' ? Num::mulDiv($gross, $off, $maund) : $off;
    }

    /** Taken back: the common purchase goes, with its money, dues and stock. The weighing stays, crossed out. */
    public static function undo(PaddyBuy $row, string $reason, ?string $userId): void
    {
        PurchaseBook::reverse(Voucher::query()->withoutGlobalScope('business')->findOrFail($row->voucher_id), $reason, $userId);
        $row->unsetRelation('voucher');
    }

    /** @return Builder<PaddyBuy> */
    public static function query(Business $b): Builder
    {
        return PaddyBuy::query()->withoutGlobalScope('business')->where('paddy_buys.business_id', $b->getKey());
    }

    /** One of this mill, or 404. */
    public static function find(Business $b, string $id): PaddyBuy
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->with(['voucher.party', 'item.baseUnit'])->findOrFail($id);
    }

    /** Purchases with paddy in them, of these days or all, the latest first. @return Builder<Voucher> */
    public static function vouchers(Business $b, ?string $from, ?string $to): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('vouchers.business_id', $b->getKey())->ofType('purchase')
            ->whereIn('vouchers.id', VoucherLine::query()->withoutGlobalScope('business')->select('voucher_id')->where('business_id', $b->getKey())->whereIn('item_id', MillGoods::ids($b, MillGood::PADDY)))
            ->when($from !== null, fn ($q) => $q->whereBetween('voucher_date', [$from, $to]))->orderByDesc('voucher_date')->orderByDesc('vouchers.created_at');
    }

    /**
     * What the purchases hold of paddy: kilos (thousandths), its price less
     * discount, carriage and labour that fell on it, names, and the weighing
     * when there is one. In two queries.
     *
     * @param  list<string>  $voucherIds
     * @return array<string, array{kg: int, price: int, charges: int, names: list<string>, row: ?PaddyBuy}> by voucher id
     */
    public static function rows(Business $b, array $voucherIds): array
    {
        if ($voucherIds === []) {
            return [];
        }

        $rows = self::query($b)->whereIn('voucher_id', $voucherIds)->get()->keyBy('voucher_id');
        $out = array_map(fn (string $id) => ['kg' => 0, 'price' => 0, 'charges' => 0, 'names' => [], 'row' => $rows[$id] ?? null], array_combine($voucherIds, $voucherIds));

        foreach (VoucherLine::query()->withoutGlobalScope('business')->whereIn('voucher_id', $voucherIds)->where('line_kind', VoucherLine::ITEM)->whereIn('item_id', MillGoods::ids($b, MillGood::PADDY))->orderBy('id')->get(['voucher_id', 'item_id', 'description', 'qty_base', 'amount_paisa', 'discount_paisa', 'meta']) as $l) {
            $o = &$out[(string) $l->voucher_id];
            $o['kg'] += Num::parse((string) $l->qty_base, Num::QTY);
            $o['price'] += $l->netPaisa();
            $o['charges'] += (int) data_get($l->meta, 'charge_share_paisa', 0);
            $o['names'][] = (string) $l->description;
            unset($o);
        }

        return $out;
    }

    /** Sums of rows that stand. @param iterable<array<string, mixed>> $rows @return array{n: int, kg: int, price: int, charges: int, sacks: int} */
    public static function add(iterable $rows): array
    {
        $all = ['n' => 0, 'kg' => 0, 'price' => 0, 'charges' => 0, 'sacks' => 0];

        foreach ($rows as $r) {
            $all['n']++;
            $all['kg'] += $r['kg'];
            $all['price'] += $r['price'];
            $all['charges'] += $r['charges'];
            $all['sacks'] += (int) $r['row']?->sacks;
        }

        return $all;
    }

    /** The purchase that took its place, when it was mended on the common page. */
    public static function mended(PaddyBuy $row): ?Voucher
    {
        return $row->voucher->isPosted() ? null : Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->ofType('purchase')->where('meta->corrects_voucher_id', $row->voucher_id)->first();
    }

    /** Words for a message to the farmer: no mobile, no address. */
    public static function words(Business $b, PaddyBuy $row): string
    {
        $v = $row->voucher;
        $due = (int) $v->total_paisa - (int) $v->paid_paisa;

        return implode("\n", array_filter([
            $b->name, __('paddy_buys.words.head', ['day' => \App\Support\Display::date($v->voucher_date), 'number' => \App\Support\Display::digits((string) $v->number)]), $v->party?->name,
            $row->item->name.($row->sacks ? ', '.__('paddy_buys.n_sacks', ['n' => \App\Support\Display::number($row->sacks)]) : ''),
            __('paddy_buys.words.weight', ['gross' => Kilos::text($row->gross(), $row->maund()), 'off' => Kilos::kg($row->off()), 'net' => Kilos::text($row->net(), $row->maund())]),
            __('paddy_buys.words.price', ['price' => Money::show((int) $row->maund_price_paisa), 'total' => Money::show((int) $v->total_paisa)]),
            __('paddy_buys.words.paid', ['paid' => Money::show((int) $v->paid_paisa)]).($due > 0 ? ', '.__('paddy_buys.words.due', ['due' => Money::show($due)]) : ''),
        ]));
    }

    // ------------------------------------------------------------------ steps

    /** One line of the common purchase: in maunds when they come out even, else in kilos at the price of a kilo. @return array<string, string> */
    private static function line(Business $b, \App\Modules\Items\Models\Item $item, string $day, int $net, int $maund, int $price): array
    {
        $unit = array_search('maund', array_map(fn (array $o) => $o['key'], ItemUnits::options($item, $b, $day)), true);

        if ($unit !== false && ($net * 1000) % $maund === 0) {
            return ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $unit, 'qty' => Num::format(intdiv($net * 1000, $maund), Num::QTY), 'rate' => Money::toTaka($price)];
        }

        // Ten-thousandths of a taka for a kilo.
        return ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => Num::format($net, Num::QTY), 'rate' => Num::format(Num::mulDiv($price * 100, 1000, $maund), Num::RATE)];
    }
}
