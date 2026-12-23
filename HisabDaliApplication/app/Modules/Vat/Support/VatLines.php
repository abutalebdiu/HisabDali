<?php

namespace App\Modules\Vat\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M13.18 VAT on voucher lines (sales, purchases and their returns). Added
 * by hand. How VAT sits on a voucher:
 *
 *  - every item line of a voucher made while VAT is on carries
 *    meta.vat = {rate_id, kind, percent, vat_paisa, inclusive}; vat_paisa
 *    is worked out on the line's amount after discount (VatMath);
 *  - VAT-exclusive prices: one "carrier" line (line_kind account, the VAT
 *    account, meta.vat_line = output|input, no discount) holds Σ of the
 *    lines' VAT, so the voucher engine's subtotal, total and due include it
 *    (the engine's total is Σ item and account lines − discount). The
 *    voucher's subtotal_paisa therefore includes the VAT: pages show
 *    subtotal − carrier as the goods' value (summary());
 *  - VAT-inclusive prices: no carrier; the VAT is inside each line's amount
 *    and the posting splits it out of income (sales) or stock (purchases);
 *  - a voucher with no VAT has neither, exactly as before batch 9.
 *
 * Posting (by the voucher types): sale Cr 2050 output VAT, sale return
 * Dr 2050; purchase Dr 1150 input VAT, purchase return Cr 1150.
 */
final class VatLines
{
    public const KINDS = ['standard', 'reduced', 'exempt', 'zero', 'none'];

    /** The VAT meta of an item line, or null. @return array{rate_id: ?string, kind: string, percent: string, vat_paisa: int, inclusive: bool}|null */
    public static function of(mixed $line): ?array
    {
        $meta = data_get($line, 'meta');
        $vat = is_array($meta) ? ($meta['vat'] ?? null) : null;

        if (! is_array($vat)) {
            return null;
        }

        return [
            'rate_id' => isset($vat['rate_id']) && $vat['rate_id'] !== '' ? (string) $vat['rate_id'] : null,
            'kind' => (string) ($vat['kind'] ?? 'none'),
            'percent' => (string) ($vat['percent'] ?? '0.00'),
            'vat_paisa' => (int) ($vat['vat_paisa'] ?? 0),
            'inclusive' => (bool) ($vat['inclusive'] ?? false),
        ];
    }

    /** VAT of an item line (0 without VAT). */
    public static function vatOf(mixed $line): int
    {
        return (int) (self::of($line)['vat_paisa'] ?? 0);
    }

    /** VAT inside an item line's amount (prices VAT-inclusive), else 0. */
    public static function inclusiveVat(mixed $line): int
    {
        $vat = self::of($line);

        return $vat !== null && $vat['inclusive'] ? $vat['vat_paisa'] : 0;
    }

    /** Is this the VAT carrier line (of 'output' or 'input' when given)? */
    public static function isCarrier(mixed $line, ?string $side = null): bool
    {
        if (data_get($line, 'line_kind') !== VoucherLine::ACCOUNT) {
            return false;
        }

        $meta = data_get($line, 'meta');
        $mark = is_array($meta) ? ($meta['vat_line'] ?? null) : null;

        return in_array($mark, ['output', 'input'], true) && ($side === null || $mark === $side);
    }

    /**
     * Sums over the lines of a voucher (arrays or models).
     *
     * @return array{vat: int, exclusive: int, inclusive: int, carrier: int, carriers: int, has_meta: bool}
     */
    public static function sums(iterable $lines): array
    {
        $out = ['vat' => 0, 'exclusive' => 0, 'inclusive' => 0, 'carrier' => 0, 'carriers' => 0, 'has_meta' => false];

        foreach ($lines as $line) {
            if (self::isCarrier($line)) {
                $out['carrier'] += (int) data_get($line, 'amount_paisa');
                $out['carriers']++;

                continue;
            }

            if (data_get($line, 'line_kind') !== VoucherLine::ITEM || ($vat = self::of($line)) === null) {
                continue;
            }

            $out['has_meta'] = true;
            $out['vat'] += $vat['vat_paisa'];
            $out[$vat['inclusive'] ? 'inclusive' : 'exclusive'] += $vat['vat_paisa'];
        }

        return $out;
    }

    /**
     * Put VAT on the item lines a builder made (arrays with amount_paisa and
     * discount_paisa final) and make the carrier line for VAT-exclusive
     * prices. Other lines are returned as they are; keys are kept.
     *
     * @param  array<int|string, array<string, mixed>>  $lines
     * @param  string  $side  'output' (sales) or 'input' (purchases)
     * @param  bool|null  $inside  true: the VAT is inside these prices, whatever the business's setting (a price agreed with the buyer, M81.11, batch 23)
     * @return array{lines: array<int|string, array<string, mixed>>, carrier: ?array<string, mixed>, vat: int, exclusive: int, inclusive: bool}
     */
    public static function apply(Business $business, array $lines, string $side, ?bool $inside = null): array
    {
        $inclusive = $inside ?? VatBook::inclusive($business);
        $itemIds = [];

        foreach ($lines as $line) {
            if (($line['line_kind'] ?? null) === VoucherLine::ITEM && ! empty($line['item_id'])) {
                $itemIds[] = (string) $line['item_id'];
            }
        }

        $rates = VatBook::ratesFor($business, $itemIds);
        $vatTotal = 0;
        $exclusive = 0;

        foreach ($lines as $key => $line) {
            if (($line['line_kind'] ?? null) !== VoucherLine::ITEM || empty($line['item_id'])) {
                continue;
            }

            $net = (int) ($line['amount_paisa'] ?? 0) - (int) ($line['discount_paisa'] ?? 0);
            $vat = VatBook::lineVatWith($rates[(string) $line['item_id']] ?? null, $net, $inclusive || ! empty($line['meta']['vat_inside'])); // batch 26: a line whose own price holds the VAT
            $lines[$key]['meta'] = array_merge((array) ($line['meta'] ?? []), ['vat' => $vat]);
            $vatTotal += $vat['vat_paisa'];

            if (! $vat['inclusive']) {
                $exclusive += $vat['vat_paisa'];
            }
        }

        if ($vatTotal > 0) {
            VatAccounts::ensure($business); // the posting names 2050 / 1150 by code
        }

        return [
            'lines' => $lines,
            'carrier' => $exclusive > 0 ? self::carrier($business, $side, $exclusive, $side === 'output' ? 'credit' : 'debit') : null,
            'vat' => $vatTotal,
            'exclusive' => $exclusive,
            'inclusive' => $inclusive,
        ];
    }

    /** The carrier line: Σ VAT-exclusive VAT on the VAT account. */
    public static function carrier(Business $business, string $side, int $amount, string $ledgerSide): array
    {
        return [
            'line_kind' => VoucherLine::ACCOUNT,
            'account_id' => VatAccounts::id($business, $side),
            'side' => $ledgerSide,
            'amount_paisa' => $amount,
            'discount_paisa' => 0,
            'description' => mb_substr(__('vat.line.'.$side, [], 'bn'), 0, 200),
            'meta' => ['vat_line' => $side],
        ];
    }

    /**
     * The VAT share of a return line (sale return or purchase return): the
     * original line's VAT in proportion to what comes back; the return that
     * closes the line takes what is left, so the shares add up exactly.
     * Null when the original line had no VAT.
     *
     * @param  int  $part  what comes back now (amount or quantity)
     * @param  int  $whole  the original line's whole (net amount or quantity)
     * @param  int  $vatBefore  VAT already taken back by earlier posted returns of this line
     * @return array{rate_id: ?string, kind: string, percent: string, vat_paisa: int, inclusive: bool}|null
     */
    public static function returnShare(mixed $original, int $part, int $whole, bool $closes, int $vatBefore): ?array
    {
        $vat = self::of($original);

        if ($vat === null) {
            return null;
        }

        $share = $closes ? max(0, $vat['vat_paisa'] - $vatBefore) : min(max(0, $vat['vat_paisa'] - $vatBefore), VatMath::share($vat['vat_paisa'], $part, $whole));

        return ['vat_paisa' => $share] + $vat;
    }

    /**
     * VAT already taken back by posted returns, original line id => paisa.
     *
     * @param  list<string>  $lineIds
     */
    public static function returnedVat(array $lineIds, string $returnType): array
    {
        if ($lineIds === []) {
            return [];
        }

        $rows = VoucherLine::withoutGlobalScope('business')
            ->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')
            ->whereIn('voucher_lines.ref_line_id', $lineIds)
            ->where('vouchers.voucher_type', $returnType)
            ->where('vouchers.status', Voucher::POSTED)
            ->get(['voucher_lines.ref_line_id', 'voucher_lines.meta']);

        $out = [];

        foreach ($rows as $row) {
            $key = (string) $row->ref_line_id;
            $out[$key] = ($out[$key] ?? 0) + self::vatOf($row);
        }

        return $out;
    }

    /**
     * Checks a voucher type runs (sale, purchase and their returns). Does
     * nothing on a voucher without VAT. Refuses: a carrier of the wrong
     * side, on another account, or twice; VAT while the business has VAT
     * off; a carrier that is not Σ of the VAT-exclusive VAT; on a sale or
     * purchase ($recompute), a line whose VAT is not the server's figure.
     *
     * @return array{vat: int, exclusive: int, inclusive: int, carrier: int, carriers: int, has_meta: bool}
     *
     * @throws VoucherException
     */
    public static function check(Business $business, Collection $lines, string $side, bool $recompute = true): array
    {
        $sums = self::sums($lines);

        if (! $sums['has_meta'] && $sums['carriers'] === 0) {
            return $sums;
        }

        foreach ($lines as $line) {
            if (data_get($line, 'line_kind') === VoucherLine::ACCOUNT && self::isCarrier($line) && ! self::isCarrier($line, $side)) {
                throw new VoucherException('vat_line', __('vat.errors.vat_line'));
            }
        }

        if ($sums['carriers'] > 1 || $sums['carrier'] !== $sums['exclusive']) {
            throw new VoucherException('vat_line', __('vat.errors.vat_line'));
        }

        if ($sums['carriers'] === 1) {
            $carrier = $lines->first(fn ($l) => self::isCarrier($l, $side));
            $code = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(data_get($carrier, 'account_id'))->value('code');

            if ((string) $code !== VatSettings::account($side)) {
                throw new VoucherException('vat_line', __('vat.errors.vat_line'));
            }
        }

        if ($recompute && $sums['vat'] > 0 && ! VatBook::enabled($business)) {
            throw new VoucherException('vat_off', __('vat.errors.vat_off'));
        }

        foreach ($lines as $line) {
            if (data_get($line, 'line_kind') !== VoucherLine::ITEM || ($vat = self::of($line)) === null) {
                continue;
            }

            $net = (int) data_get($line, 'amount_paisa') - (int) data_get($line, 'discount_paisa', 0);

            if (! in_array($vat['kind'], self::KINDS, true) || $vat['vat_paisa'] < 0 || $vat['vat_paisa'] > max(0, $net)) {
                throw new VoucherException('server_computed', __('vat.errors.vat_line'));
            }

            if ($recompute) {
                $hundredths = in_array($vat['kind'], (array) VatSettings::get('zero_percent_kinds'), true) || $vat['kind'] === 'none' ? 0 : VatMath::hundredths($vat['percent']);

                if (VatMath::vat($net, $hundredths, $vat['inclusive']) !== $vat['vat_paisa']) {
                    throw new VoucherException('server_computed', __('vat.errors.vat_line'));
                }
            }
        }

        return $sums;
    }

    /**
     * What a page shows for one voucher: Σ VAT, the carrier, whether prices
     * were VAT-inclusive, and the goods' value (subtotal without the carrier).
     *
     * @return array{vat: int, carrier: int, inclusive: bool, goods_subtotal: int, has_vat: bool}
     */
    public static function summary(Voucher $voucher, ?Collection $lines = null): array
    {
        $lines ??= VoucherLine::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->get();
        $sums = self::sums($lines);

        return [
            'vat' => $sums['vat'],
            'carrier' => $sums['carrier'],
            'inclusive' => $sums['inclusive'] > 0 && $sums['exclusive'] === 0,
            'goods_subtotal' => (int) $voucher->subtotal_paisa - $sums['carrier'],
            'has_vat' => $sums['has_meta'],
        ];
    }
}
