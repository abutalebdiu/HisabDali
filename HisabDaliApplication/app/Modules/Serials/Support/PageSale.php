<?php

namespace App\Modules\Serials\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\PhoneGoods\Support\ShopSettings;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Display;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Support\Collection;

/**
 * M63.01 A person sells at a page (the sale form, the counter, a form of
 * another module): the numbers typed or scanned on a line become the pieces
 * they stand for, and a line of goods with a number is refused without them.
 *
 *   $input['items'] = PageSale::ready($business, $input['items']);   // before SalesService::createSale
 *
 * A row may carry 'numbers' (text: one or more, by line, comma or space) or
 * 'serials' (ids of serial_units); it comes back with 'serials'. Rows of other
 * goods come back as they were. The fields on a form are the partials
 * serials::partials.numbers and serials::partials.script. Added by hand (batch 38).
 */
final class PageSale
{
    /**
     * @param  list<array<string, mixed>>  $rows  item_id, qty, unit_id, numbers, serials
     * @return list<array<string, mixed>>
     *
     * @throws VoucherException
     */
    public static function ready(Business $b, array $rows): array
    {
        return self::read($b, $rows, true);
    }

    /** The same for a bill that is made already (without internet): a number that is not there stays open instead of refusing the bill. @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    public static function loose(Business $b, array $rows): array
    {
        return self::read($b, $rows, false);
    }

    /** Numbers out of one field. @return list<string> */
    public static function split(?string $text): array
    {
        return SerialText::all($text);
    }

    /**
     * For the page: the goods with numbers, and which stand in the stock.
     *
     * @return array<string, array{kind: string, list: list<list<string>>}> by item
     */
    public static function choices(Business $b): array
    {
        if (! ModuleSwitch::on($b, 'M63')) {
            return [];
        }

        $goods = PhoneGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('number_kind', '!=', 'none')->pluck('number_kind', 'item_id');
        $units = $goods->isEmpty() ? collect() : SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', SerialUnit::IN_STOCK)->orderBy('created_at')->orderBy('number')->toBase()->get(['item_id', 'number', 'number2'])->groupBy('item_id');
        $most = (int) ShopSettings::get('list_most');

        return $goods->map(fn (string $kind, string $id) => ['kind' => $kind, 'list' => $units->get($id, collect())->take($most)->map(fn ($u) => array_values(array_filter([$u->number, $u->number2])))->values()->all()])->all();
    }

    /** Pieces of a sale that are still out, by its line: what can come back. @return array<string, Rows<int, SerialUnit>> */
    public static function out(Voucher $sale): array
    {
        return self::ofBusiness($sale) ? SerialUnit::query()->withoutGlobalScope('business')->where('sale_voucher_id', $sale->getKey())->where('state', SerialUnit::SOLD)->orderBy('created_at')->orderBy('number')->get()->groupBy('sale_line_id')->all() : [];
    }

    /** Pieces of a purchase that are in the shop, by item: what can go back. @return array<string, Rows<int, SerialUnit>> */
    public static function here(Voucher $purchase): array
    {
        return self::ofBusiness($purchase) ? SerialUnit::query()->withoutGlobalScope('business')->where('purchase_voucher_id', $purchase->getKey())->where('state', SerialUnit::IN_STOCK)->orderBy('created_at')->orderBy('number')->get()->groupBy('item_id')->all() : [];
    }

    /** Before a return is written at the page: which of several pieces came back has to be said. @param array<string, array<string, mixed>> $lines by sale line @throws VoucherException */
    public static function checkBack(Voucher $sale, array $lines): void
    {
        $missing = ($out = self::out($sale)) === [] ? [] : Missing::ofSale($sale);

        foreach ($lines as $lineId => $row) {
            self::said($out[$lineId] ?? null, $row, (int) ($missing[$lineId]['missing'] ?? 0), 'choose_back');
        }
    }

    /** The same for goods that go back to a supplier. @param array<string, array<string, mixed>> $lines by purchase line */
    public static function checkSentBack(Voucher $purchase, array $lines): void
    {
        $here = self::here($purchase);
        $missing = $here === [] ? [] : Missing::ofPurchase($purchase);
        $items = $here === [] ? collect() : $purchase->lines()->pluck('item_id', 'id');

        foreach ($lines as $lineId => $row) {
            $item = (string) ($items[$lineId] ?? '');
            self::said($here[$item] ?? null, $row, (int) ($missing[$item]['missing'] ?? 0), 'choose_sent');
        }
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<int, SerialUnit>|null $units @param array<string, mixed> $row */
    private static function said(?Collection $units, array $row, int $without, string $reason): void
    {
        $qty = (int) floor((float) ($row['qty'] ?? 0));

        if ($units === null || $qty <= 0) {
            return;
        }

        $chosen = count(array_filter((array) ($row['serials'] ?? [])));

        // Named all; or all of them come back; or as many as could be pieces without a number.
        if ($chosen > $qty || ($chosen < $qty - $without && ! ($chosen === 0 && $qty >= $units->count() + $without))) {
            throw SerialRefusal::of($reason, ['count' => Display::number($qty)], 'lines');
        }
    }

    private static function ofBusiness(Voucher $v): bool
    {
        return ModuleSwitch::on(Business::query()->findOrFail($v->business_id), 'M63');
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private static function read(Business $b, array $rows, bool $strict): array
    {
        $ids = array_values(array_unique(array_filter(array_column($rows, 'item_id'), is_string(...))));
        $goods = $ids === [] || ! ModuleSwitch::on($b, 'M63') ? collect() : PhoneGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('item_id', $ids)->where('number_kind', '!=', 'none')->with(['item.baseUnit', 'item.packUnit'])->get()->keyBy('item_id');
        $ask = $strict && ShopSettings::of($b)['ask_number'] === 1;
        $used = [];

        foreach ($rows as $i => $row) {
            $good = $goods[$row['item_id'] ?? ''] ?? null;
            $typed = self::split(is_string($row['numbers'] ?? null) ? $row['numbers'] : null);
            unset($rows[$i]['numbers']);

            if ($good === null) {
                unset($rows[$i]['serials']);

                continue;
            }

            $units = self::units($b, $good->item, $typed, array_filter((array) ($row['serials'] ?? []), is_string(...)), $strict, "items.$i.numbers");
            $units = $units->reject(fn (SerialUnit $u) => ! $strict && isset($used[(string) $u->id]));
            $milli = self::pieces($b, $good->item, $row);
            $qty = intdiv($milli, 1000);

            if ($strict && $milli % 1000 !== 0) {
                throw SerialRefusal::of('whole', ['name' => $good->item->name], "items.$i.qty");
            }

            foreach ($units as $unit) {
                isset($used[(string) $unit->id]) && throw SerialRefusal::of('twice', ['number' => $unit->number], "items.$i.numbers");
                $used[(string) $unit->id] = true;
            }

            if ($strict && $units->count() > $qty) {
                throw SerialRefusal::of('too_many', ['name' => $good->item->name, 'count' => Display::number($units->count()), 'qty' => Display::number($qty)], "items.$i.numbers");
            }
            if ($ask && $units->count() < $qty) {
                throw SerialRefusal::of('missing', ['name' => $good->item->name, 'count' => Display::number($qty - $units->count()), 'kind' => __('serials.kinds.'.$good->number_kind)], "items.$i.numbers");
            }

            $rows[$i]['serials'] = $units->take($qty)->modelKeys();
        }

        return $rows;
    }

    /** @param list<string> $typed @param list<string> $ids @return Rows<int, SerialUnit> */
    private static function units(Business $b, Item $item, array $typed, array $ids, bool $strict, string $field): Rows
    {
        $found = SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $item->getKey())->where('state', SerialUnit::IN_STOCK)
            ->where(fn ($q) => $q->whereIn('number', $typed)->orWhereIn('number2', $typed)->orWhereIn('id', array_values(array_filter($ids, \Illuminate\Support\Str::isUuid(...)))))->orderBy('created_at')->orderBy('number')->get();
        $known = $found->pluck('number')->merge($found->pluck('number2'))->filter()->all();

        if ($strict && ($no = array_values(array_diff($typed, $known))) !== []) {
            $other = Serials::find($b, $no[0]);

            throw match (true) {
                $other === null => SerialRefusal::of('not_known', ['number' => $no[0], 'name' => $item->name], $field),
                (string) $other->item_id !== (string) $item->getKey() => SerialRefusal::of('other_good', ['number' => $no[0], 'name' => $other->item?->name], $field),
                default => SerialRefusal::of('not_in_stock', ['number' => $no[0]], $field),
            };
        }

        return $found;
    }

    /** How many pieces a row is, in thousandths. @param array<string, mixed> $row */
    private static function pieces(Business $b, Item $item, array $row): int
    {
        $factor = ItemUnits::factor($item, $b, filled($row['unit_id'] ?? null) ? (string) $row['unit_id'] : (string) $item->base_unit_id);

        return $factor === null ? 0 : Num::toBase(Num::parse((string) ($row['qty'] ?? '1'), Num::QTY), $factor);
    }
}
