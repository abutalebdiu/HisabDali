<?php

namespace App\Modules\CodRemits\Support;

use App\Models\Business;
use App\Modules\BankRecon\Support\StatementReader;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\BanglaInput;
use Illuminate\Support\Collection;

/**
 * M18.07 Reads a courier's own payment sheet (rows of plain cells from
 * Imports\Support\SheetReader::raw) and finds the order of each row: by the
 * order's number, else the consignment number, else the last digits of the
 * mobile together with the same amount. A row that fits none is never
 * dropped silently: it comes back in "left" with the reason. Added by hand
 * (batch 16).
 */
final class RemitReader
{
    /**
     * @param  array<int, list<string>>  $rows
     * @param  Collection<int, object>  $orders  what this carrier has (CarriedMoney::orders)
     * @return array{lines: array<string, array{handed: int, charge: int}>, left: list<array{row: int, why: string, text: string}>, other_charge: int}
     *
     * @throws CodRemitException columns
     */
    public static function read(Business $business, array $rows, Collection $orders): array
    {
        [$header, $map] = self::columns($rows);
        $lines = [];
        $left = [];
        $other = 0;

        foreach ($rows as $no => $cells) {
            if ($no <= $header || self::isSum($cells)) {
                continue;
            }

            $cell = fn (string $column) => isset($map[$column]) ? trim((string) ($cells[$map[$column]] ?? '')) : '';
            $amount = $cell('amount') === '' ? 0 : StatementReader::money($cell('amount'));
            $charge = array_sum(array_map(fn (string $c) => $cell($c) === '' ? 0 : abs((int) StatementReader::money($cell($c))), ['charge', 'cod_charge']));

            if ($cell('order').$cell('tracking').$cell('mobile') === '' && (int) $amount === 0 && $charge === 0) {
                continue;
            }

            $skip = function (string $why) use (&$left, $no, $cells) {
                $left[] = ['row' => (int) $no, 'why' => $why, 'text' => mb_substr(implode(' | ', array_filter($cells, fn ($c) => trim((string) $c) !== '')), 0, 160)];
            };

            if ($amount === null || $amount < 0) {
                $skip('amount');

                continue;
            }

            [$found, $why] = self::find($orders, $cell('order'), $cell('tracking'), $cell('mobile'), $amount);

            if ($found === null) {
                // Goods that came back cost something as well: their charge belongs to no order's money.
                if (($why = self::why($business, $cell('order'), $cell('tracking'), $why)) === 'came_back' && $amount === 0) {
                    $other += $charge;
                }

                $skip($why);

                continue;
            }

            if (isset($lines[$found])) {
                $skip('twice');

                continue;
            }

            $lines[$found] = ['handed' => $amount, 'charge' => $charge];
        }

        return ['lines' => $lines, 'left' => $left, 'other_charge' => $other];
    }

    /** @param array<int, list<string>> $rows @return array{0: int, 1: array<string, int>} the heading row and column => position */
    private static function columns(array $rows): array
    {
        $names = (array) CodRemitSettings::get('headers');

        foreach (array_slice($rows, 0, (int) CodRemitSettings::get('header_rows'), true) as $no => $cells) {
            $map = [];

            // The names are in order of how sure they are, so "collected amount" wins over "amount".
            foreach ($names as $column => $words) {
                foreach ($words as $word) {
                    $i = array_search($word, array_map(self::plain(...), $cells), true);

                    if ($i !== false && ! in_array($i, $map, true)) {
                        $map[$column] = (int) $i;

                        break;
                    }
                }
            }

            if (isset($map['amount']) && (isset($map['order']) || isset($map['tracking']) || isset($map['mobile']))) {
                return [(int) $no, $map];
            }
        }

        throw new CodRemitException('columns', field: 'file');
    }

    /** @param Collection<int, object> $orders @return array{0: ?string, 1: string} the order's id, or null and why there is none */
    private static function find(Collection $orders, string $number, string $tracking, string $mobile, int $amount): array
    {
        $wanted = self::numbers($number);
        $hit = $wanted === [] ? null : $orders->first(fn ($o) => in_array($o->number, $wanted, true));
        $hit ??= $tracking === '' ? null : $orders->first(fn ($o) => in_array(self::code($tracking), array_map(self::code(...), array_filter([(string) $o->tracking_no, (string) ($o->consignment_no ?? '')], filled(...))), true));

        if ($hit !== null) {
            return [(string) $hit->order_id, ''];
        }

        $digits = (string) preg_replace('/\D/', '', (string) BanglaInput::digits($mobile));

        if ($wanted !== [] || strlen($digits) < (int) CodRemitSettings::get('mobile_digits')) {
            return [null, 'not_found'];
        }

        $same = $orders->filter(fn ($o) => str_ends_with((string) $o->buyer_mobile, substr($digits, -10)))->values();
        $exact = $same->filter(fn ($o) => $o->left === $amount)->values();

        return match (true) {
            $exact->count() === 1 => [(string) $exact[0]->order_id, ''],
            $exact->count() > 1 => [null, 'many'],
            $same->isNotEmpty() => [null, 'other_amount'],
            default => [null, 'not_found'],
        };
    }

    /** A better reason when the number is one of the seller's own orders. */
    private static function why(Business $business, string $number, string $tracking, string $why): string
    {
        $numbers = self::numbers($number);
        $order = $why !== 'not_found' || ($numbers === [] && $tracking === '') ? null : SellerOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where(fn ($q) => $q->whereIn('number', $numbers)->when($tracking !== '', fn ($w) => $w->orWhereRaw('lower(tracking_no) = ?', [mb_strtolower(trim($tracking))])))->first();

        return match (true) {
            $order === null => $why,
            $order->state === SellerOrder::CAME_BACK => 'came_back',
            $order->isPaid() => 'paid',
            default => 'not_theirs',
        };
    }

    /** SO-26-000001 out of whatever stands around it. @return list<string> */
    private static function numbers(string $text): array
    {
        preg_match_all('/SO-\d{2}-\d{6,10}/', mb_strtoupper((string) BanglaInput::digits($text)), $m);

        return $m[0];
    }

    private static function code(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[\s-]+/u', '', (string) BanglaInput::digits($text)));
    }

    /** @param list<string> $cells */
    private static function isSum(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (($cell = self::plain((string) $cell)) !== '') {
                return in_array($cell, (array) CodRemitSettings::get('not_rows'), true);
            }
        }

        return true;
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower((string) preg_replace('/\((bdt|tk\.?|৳|টাকা)\)/iu', '', $text))), " .:\u{00A0}");
    }
}
