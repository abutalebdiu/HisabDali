<?php

namespace App\Modules\Serials\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\Serials\Models\SerialMove;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M63.01 IMEI and serial numbers of goods: what a number has to look like,
 * writing down what came in, finding one. With SerialBook (vouchers) the only
 * writer of serial_units, serial_numbers and serial_moves.
 *
 * For other modules:
 *   Serials::clean('৩৫-২০৯ ...')      digits, spaces and dashes put right; null when nothing is left
 *   Serials::imeiOk($clean)           15 digits with a right check digit
 *   Serials::add($b, $item, [['number' => '…', 'number2' => null, 'anyway' => false]], $purchase, $userId)
 *   Serials::find($b, $number)        the piece with this number: the one in stock, else the latest
 *   Serials::ofSale($sale)            the pieces that went out with a sale and are still out
 *
 * On a sale the pieces travel as 'serials' (list of unit ids) on a row of
 * items of SalesService::createSale. SerialWatcher ties them, whoever wrote
 * the sale; a page where a person sells calls PageSale::check($b, $items)
 * first, which refuses a line without its numbers. A refusal is a
 * VoucherException. Added by hand (batch 38).
 */
final class Serials
{
    /** As it is kept: English digits, no spaces, dashes, dots or slashes, upper case; null when nothing is left. */
    public static function clean(?string $n): ?string
    {
        $n = mb_strtoupper((string) preg_replace('/[\s\-‐-―.\/_:#]+/u', '', (string) BanglaInput::digits((string) $n)));

        return $n === '' ? null : mb_substr($n, 0, 60);
    }

    /** Fifteen digits of which the last is the check digit (Luhn). */
    public static function imeiOk(string $n): bool
    {
        if (preg_match('/^\d{15}$/', $n) !== 1) {
            return false;
        }

        $sum = 0;

        foreach (str_split($n) as $i => $d) {
            $d = (int) $d * ($i % 2 === 1 ? 2 : 1);
            $sum += $d > 9 ? $d - 9 : $d;
        }

        return $sum % 10 === 0;
    }

    /** Letters and digits, 4 to 40. */
    public static function serialOk(string $n): bool
    {
        return preg_match('/^[A-Z0-9]{4,40}$/', $n) === 1;
    }

    /**
     * Write down pieces that came in: with a purchase, or (without one) what
     * stands in the shop already. Never more than were bought, or than stand
     * in the stock without a number.
     *
     * @param  list<array{number: string, number2?: ?string, anyway?: bool}>  $numbers
     * @return Collection<int, SerialUnit>
     *
     * @throws VoucherException
     */
    public static function add(Business $b, Item $item, array $numbers, ?Voucher $from, string $userId, ?string $note = null): Collection
    {
        try {
            return DB::transaction(function () use ($b, $item, $numbers, $from, $userId, $note) {
                $good = self::lockGood($b, (string) $item->getKey());

                if ($good === null || ! $good->numbered()) {
                    throw SerialRefusal::of('not_numbered', ['name' => $item->name]);
                }
                if ($from !== null && ((string) $from->business_id !== (string) $b->getKey() || $from->voucher_type !== 'purchase' || ! Voucher::query()->withoutGlobalScope('business')->whereKey($from->getKey())->where('status', Voucher::POSTED)->exists())) {
                    throw SerialRefusal::of('purchase_gone');
                }

                $rows = self::checked($good, $numbers);

                if ($rows === []) {
                    throw SerialRefusal::of('none');
                }

                // Never more than stand there, also of an old purchase whose pieces were sold before the shop wrote numbers.
                $most = min(Missing::inStock($b, (string) $item->getKey()), $from === null ? PHP_INT_MAX : (Missing::ofPurchase($from)[(string) $item->getKey()]['missing'] ?? 0));

                if (count($rows) > $most) {
                    throw SerialRefusal::of($from !== null ? 'more_than_bought' : 'more_than_stock', ['name' => $item->name, 'count' => Display::number(count($rows)), 'most' => Display::number(max(0, $most))]);
                }

                self::free($b, array_merge(array_column($rows, 'number'), array_filter(array_column($rows, 'number2'))));
                $units = (new SerialUnit)->newCollection();

                foreach ($rows as $row) {
                    $unit = new SerialUnit;
                    $unit->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'number' => $row['number'], 'number2' => $row['number2'], 'kind' => $good->number_kind, 'state' => SerialUnit::IN_STOCK,
                        'purchase_voucher_id' => $from?->getKey(), 'note' => $note === null ? null : mb_substr($note, 0, 250), 'created_by' => $userId])->save();
                    self::writeNumbers($unit, true);
                    self::move($unit, 'came', SerialUnit::IN_STOCK, $from, null, $userId, $row['anyway'] ? (string) __('serials.kept_anyway', [], 'bn') : null);
                    $units->push($unit);
                }

                Audit::record('commerce.phone_shop.serial.created', $good, summary: (string) __('serials.audit.added', ['name' => $item->name, 'count' => count($rows)], 'bn'), meta: ['count' => count($rows), 'purchase' => $from?->number], business: $b);

                return $units;
            });
        } catch (UniqueConstraintViolationException) {
            throw SerialRefusal::of('there_already_one');
        }
    }

    /** The piece with this number (either of two): the one in stock, else the latest written. */
    public static function find(Business $b, string $number): ?SerialUnit
    {
        $n = self::clean($number);

        return $n === null ? null : SerialUnit::query()->withoutGlobalScope('business')->where('serial_units.business_id', $b->getKey())->where('state', '!=', SerialUnit::DROPPED)
            ->whereIn('id', DB::table('serial_numbers')->where('business_id', $b->getKey())->where('number', $n)->select('serial_unit_id'))
            ->orderByRaw("case when state = 'in_stock' then 0 else 1 end")->orderByDesc('created_at')->orderByDesc('id')->with(['item', 'good'])->first();
    }

    /** The pieces that went out with a sale and did not come back. @return Collection<int, SerialUnit> */
    public static function ofSale(Voucher $sale): Collection
    {
        return SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $sale->business_id)->where('sale_voucher_id', $sale->getKey())->where('state', SerialUnit::SOLD)->orderBy('created_at')->orderBy('number')->get();
    }

    // ------------------------------------------------------------ for this module only

    /** What this shop keeps of the number of an item, locked: everything about numbers of one good waits for its turn here. */
    public static function lockGood(Business $b, string $itemId): ?PhoneGood
    {
        return PhoneGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->lockForUpdate()->first();
    }

    /**
     * Numbers as typed, cleaned and looked at one by one.
     *
     * @param  list<array{number: string, number2?: ?string, anyway?: bool}>  $numbers
     * @return list<array{number: string, number2: ?string, anyway: bool}>
     */
    public static function checked(PhoneGood $good, array $numbers): array
    {
        $rows = [];
        $seen = [];

        foreach ($numbers as $row) {
            $one = self::clean($row['number'] ?? null);
            $two = self::clean($row['number2'] ?? null);
            $anyway = ! empty($row['anyway']);

            if ($one === null) {
                continue;
            }

            foreach (array_filter([$one, $two]) as $n) {
                self::mustFit($good->number_kind, $n, $anyway);

                if (isset($seen[$n])) {
                    throw SerialRefusal::of('twice', ['number' => $n]);
                }

                $seen[$n] = true;
            }

            $rows[] = ['number' => $one, 'number2' => $two, 'anyway' => $anyway && $good->number_kind === 'imei' && ! self::imeiOk($one)];
        }

        return $rows;
    }

    /** @throws VoucherException */
    public static function mustFit(string $kind, string $n, bool $anyway): void
    {
        if ($kind === 'imei' && ! $anyway && ! self::imeiOk($n)) {
            throw SerialRefusal::of(preg_match('/^\d{15}$/', $n) === 1 ? 'imei_digit' : 'imei', ['number' => $n]);
        }
        if (! self::serialOk($n)) {
            throw SerialRefusal::of('serial', ['number' => $n]);
        }
    }

    /** None of these stands in the stock already. @param list<string> $numbers */
    public static function free(Business $b, array $numbers, ?string $except = null): void
    {
        $there = DB::table('serial_numbers as n')->join('serial_units as u', 'u.id', '=', 'n.serial_unit_id')->join('items as i', 'i.id', '=', 'u.item_id')
            ->where('n.business_id', $b->getKey())->where('n.live', true)->whereIn('n.number', $numbers)->when($except !== null, fn ($q) => $q->where('n.serial_unit_id', '!=', $except))->first(['n.number', 'i.name']);

        if ($there !== null) {
            throw SerialRefusal::of('there_already', ['number' => $there->number, 'name' => $there->name]);
        }
    }

    /** The numbers of a piece as rows of their own; $live while it stands in the stock. */
    public static function writeNumbers(SerialUnit $unit, bool $live): void
    {
        DB::table('serial_numbers')->where('serial_unit_id', $unit->getKey())->delete();

        foreach (array_filter([1 => $unit->number, 2 => $unit->number2]) as $slot => $n) {
            DB::table('serial_numbers')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'business_id' => $unit->business_id, 'serial_unit_id' => $unit->getKey(), 'slot' => $slot, 'number' => $n, 'live' => $live]);
        }
    }

    /** One line of its history; the number is the one it had then ($old: the one it had before). */
    public static function move(SerialUnit $unit, string $kind, string $state, ?Voucher $v, ?VoucherLine $line, ?string $userId, ?string $note = null, ?string $entryId = null, ?string $old = null): SerialMove
    {
        $move = new SerialMove;
        $move->forceFill(['business_id' => $unit->business_id, 'serial_unit_id' => $unit->getKey(), 'kind' => $kind, 'state' => $state, 'voucher_id' => $v?->getKey(), 'voucher_line_id' => $line?->getKey(), 'stock_entry_id' => $entryId,
            'number' => mb_substr($old ?? $unit->label(), 0, 90), 'note' => $note === null ? null : mb_substr($note, 0, 250), 'created_by' => $userId])->save();

        return $move;
    }
}
