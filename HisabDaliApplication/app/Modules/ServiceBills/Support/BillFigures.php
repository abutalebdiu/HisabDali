<?php

namespace App\Modules\ServiceBills\Support;

use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Models\ServiceQuoteLine;
use App\Modules\ServicePlans\Support\ContractOff;
use App\Modules\Stock\Support\Num;

/**
 * M81.09, M81.14 What a job comes to, line by line, and what HisabDali gets
 * of it. Reads only, so a page can show it before the end as well.
 *
 *  - a fixed price or an hourly one: the booked option times the quantity, at
 *    the price that was locked with the booking;
 *  - after a visit with a quote: the visit charge (left out where the terms
 *    say so and the buyer said yes to a quote);
 *  - both: every quote the buyer said yes to, labour and parts;
 *  - a discount that was agreed when it was booked (terms less_bp, M81.16): a
 *    line of its own below zero (kind less), on the labour. On a visit of a
 *    yearly contract it is the one of that contract instead, on labour and on
 *    parts (ContractOff, batch 51): never both;
 *  - the fee of the buyer for HisabDali, if there is anything to pay at all.
 *
 * Commission is on labour and visit, or on parts too, as the terms of the
 * booking say, on what is left of them after that discount; VAT on it as with a seller's order. A fee for each job counts
 * only when the provider gets something for it. Added by hand (batch 23).
 */
final class BillFigures
{
    /**
     * @param  ServiceQuote|null  $with  what it comes to when the buyer says yes to this one as well
     * @return array{lines: list<array{kind: string, name_bn: string, name_en: ?string, unit: ?string, qty: string, unit_paisa: int, amount_paisa: int, item_id: ?string}>, labour_paisa: int, parts_paisa: int,
     *     visit_paisa: int, cancel_paisa: int, less_paisa: int, less_parts_paisa: int, service_fee_paisa: int, total_paisa: int, commission_bp: int, commission_base_paisa: int, commission_paisa: int, vat_paisa: int, job_fee_paisa: int}
     */
    public static function work(ServiceBooking $booking, ?ServiceQuote $with = null): array
    {
        $quotes = $booking->quotes()->where('state', ServiceQuote::APPROVED)->with('lines')->get();
        $with === null || $quotes->push($with);
        $lines = [];

        if ($booking->price_type !== 'visit_quote') {
            $service = (array) $booking->service_name;
            $option = (array) $booking->option_name;
            $name = fn (string $l) => implode(', ', array_filter([$service[$l] ?? $service['bn'] ?? '', $option[$l] ?? $option['bn'] ?? '']));
            $lines[] = self::line('work', $name('bn'), $name('en'), $booking->price_type === 'hourly' ? 'hour' : null, (string) $booking->quantity, (int) $booking->unit_paisa, (int) $booking->unit_paisa * $booking->quantity);
        } elseif ((int) $booking->visit_paisa > 0 && ! ($quotes->isNotEmpty() && $booking->term('visit_in_quote'))) {
            $lines[] = self::line('visit', self::words('visit', 'bn'), self::words('visit', 'en'), null, '1', (int) $booking->visit_paisa, (int) $booking->visit_paisa);
        }

        foreach ($quotes as $quote) {
            foreach ($quote->lines as $line) {
                /** @var ServiceQuoteLine $line */
                $lines[] = self::line($line->kind, (string) $line->name, null, $line->unit, (string) $line->qty, (int) $line->unit_paisa, (int) $line->amount_paisa, $line->item_id === null ? null : (string) $line->item_id);
            }
        }

        $sum = fn (string ...$kinds) => array_sum(array_map(fn (array $l) => in_array($l['kind'], $kinds, true) ? $l['amount_paisa'] : 0, $lines));
        $figures = ['labour_paisa' => $sum('work', 'labour'), 'parts_paisa' => $sum('part'), 'visit_paisa' => $sum('visit'), 'cancel_paisa' => 0];
        $contract = ContractOff::of($booking);
        $bp = $booking->service_contract_id === null ? (int) $booking->term('less_bp') : (int) ($contract['labour_bp'] ?? 0);
        $lessParts = Num::mulDiv($figures['parts_paisa'], (int) ($contract['parts_bp'] ?? 0), 10000);
        $less = Num::mulDiv($figures['labour_paisa'], max(0, min(10000, $bp)), 10000) + $lessParts;

        if ($less > 0) {
            $name = fn (string $l) => $contract === null ? (string) __('service_bill.lines.less', ['percent' => self::percent($bp, $l)], $l) : ContractOff::line($contract, $l);
            $lines[] = self::line('less', $name('bn'), $name('en'), null, '1', -$less, -$less);
        }

        $own = array_sum($figures) - $less;
        $fee = $own > 0 ? max(0, (int) $booking->term('buyer_fee_paisa')) : 0;

        if ($fee > 0) {
            $lines[] = self::line('fee', self::words('fee', 'bn'), self::words('fee', 'en'), null, '1', $fee, $fee);
        }

        $bp = max(0, min(10000, (int) $booking->term('commission_bp')));
        $base = $figures['labour_paisa'] - ($less - $lessParts) + $figures['visit_paisa'] + ($booking->term('commission_base') === 'all' ? $figures['parts_paisa'] - $lessParts : 0);
        $commission = Num::mulDiv($base, $bp, 10000);

        return ['lines' => $lines] + $figures + [
            'less_paisa' => $less, 'less_parts_paisa' => $lessParts, 'service_fee_paisa' => $fee, 'total_paisa' => $own + $fee, 'commission_bp' => $bp, 'commission_base_paisa' => $bp > 0 ? $base : 0, 'commission_paisa' => $commission,
            'vat_paisa' => Num::mulDiv($commission, CommissionSettings::bp('vat_percent'), 10000), 'job_fee_paisa' => $own > 0 ? max(0, (int) $booking->term('job_fee_paisa')) : 0,
        ];
    }

    /** The charge of a cancel that came too late: all of it is the provider's. @return array<string, mixed> as work() */
    public static function cancel(int $paisa): array
    {
        return ['lines' => [self::line('cancel', self::words('cancel', 'bn'), self::words('cancel', 'en'), null, '1', $paisa, $paisa)],
            'labour_paisa' => 0, 'parts_paisa' => 0, 'visit_paisa' => 0, 'cancel_paisa' => $paisa, 'less_paisa' => 0, 'less_parts_paisa' => 0, 'service_fee_paisa' => 0, 'total_paisa' => $paisa,
            'commission_bp' => 0, 'commission_base_paisa' => 0, 'commission_paisa' => 0, 'vat_paisa' => 0, 'job_fee_paisa' => 0];
    }

    /** What HisabDali gets out of a bill or a preview. @param array<string, mixed>|\App\Modules\ServiceBills\Models\ServiceBill $f */
    public static function ours($f): int
    {
        return (int) $f['commission_paisa'] + (int) $f['vat_paisa'] + (int) $f['job_fee_paisa'] + (int) $f['service_fee_paisa'];
    }

    /** "৭.৫" of 750, in this language. */
    public static function percent(int $bp, ?string $locale = null): string
    {
        $plain = rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.');

        return ($locale ?? app()->getLocale()) === 'en' ? $plain : strtr($plain, array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
    }

    /** @return array{kind: string, name_bn: string, name_en: ?string, unit: ?string, qty: string, unit_paisa: int, amount_paisa: int, item_id: ?string} */
    private static function line(string $kind, string $bn, ?string $en, ?string $unit, string $qty, int $each, int $amount, ?string $itemId = null): array
    {
        return ['kind' => $kind, 'name_bn' => mb_substr($bn, 0, 200), 'name_en' => $en === null ? null : mb_substr($en, 0, 200), 'unit' => $unit, 'qty' => $qty, 'unit_paisa' => $each, 'amount_paisa' => $amount, 'item_id' => $itemId];
    }

    private static function words(string $kind, string $locale): string
    {
        return (string) __('service_bill.lines.'.$kind, [], $locale);
    }
}
