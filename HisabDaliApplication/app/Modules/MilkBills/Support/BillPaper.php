<?php

namespace App\Modules\MilkBills\Support;

use App\Models\Business;
use App\Modules\DairyMilk\Support\MilkSheet;
use App\Modules\Ledger\Support\Money;
use App\Modules\MilkBills\Models\MilkBill;
use App\Modules\MilkRounds\Support\Deliveries;
use App\Support\Display;
use Illuminate\Support\Collection;

/** M58.05 A bill in lines and words: for the page, the paper and a message. Reads only. Added by hand (batch 36). */
final class BillPaper
{
    /**
     * Day by day: a line for each price of a day.
     *
     * @param  Collection<int, MilkBill>|list<MilkBill>  $bills
     * @return array<string, list<array{day: string, morning: ?float, evening: ?float, price: int, note: ?string, paisa: int}>> by bill id
     */
    public static function lines(Business $b, iterable $bills): array
    {
        $ids = collect($bills)->map(fn (MilkBill $m) => (string) $m->getKey())->all();
        $rows = $ids === [] ? collect() : Deliveries::priced($b)->whereIn('d.milk_bill_id', $ids)->orderBy('d.day')->orderByDesc('d.time')->get();
        $out = array_fill_keys($ids, []);

        foreach ($rows as $r) {
            $day = substr((string) $r->day, 0, 10);
            $key = $day.'|'.$r->price.'|'.$r->price_note;
            $line = &$out[$r->milk_bill_id][$key];
            $line ??= ['day' => $day, 'morning' => null, 'evening' => null, 'price' => (int) $r->price, 'note' => $r->price_note, 'paisa' => 0];
            $line[$r->time] = (float) $r->qty;
            $line['paisa'] += (int) $r->paisa;
            unset($line);
        }

        return array_map(array_values(...), $out);
    }

    /** "০১-১২-২০২৬ থেকে ৩১-১২-২০২৬". */
    public static function period(MilkBill $bill, ?string $locale = null): string
    {
        return (string) __('milk_bills.from_to', ['from' => Display::date($bill->from_on), 'to' => Display::date($bill->to_on)], $locale);
    }

    /** What he can send himself; no mobile number, no link. @param array{paid: int, owed: int, due: int, state: string} $money */
    public static function message(Business $b, MilkBill $bill, array $money): string
    {
        $before = $money['due'] - $money['owed'];

        return implode("\n", array_filter([
            __('milk_bills.message.head', ['business' => $b->name]),
            __('milk_bills.message.who', ['name' => $bill->customer->party->name]),
            __('milk_bills.message.milk', ['period' => self::period($bill), 'litre' => Display::quantity($bill->litres), 'sum' => Money::show($bill->gross_paisa)]),
            $bill->less_paisa > 0 ? __('milk_bills.message.less', ['sum' => Money::show($bill->less_paisa)]).($bill->less_note ? ' ('.$bill->less_note.')' : '') : null,
            __('milk_bills.message.total', ['sum' => Money::show($bill->total_paisa)]),
            $money['paid'] > 0 ? __('milk_bills.message.paid', ['sum' => Money::show($money['paid'])]) : null,
            $before > 0 ? __('milk_bills.message.before', ['sum' => Money::show($before)]) : null,
            $money['due'] > 0 ? __('milk_bills.message.due', ['sum' => Money::show($money['due'])]) : ($money['due'] < 0 ? __('milk_bills.message.ahead', ['sum' => Money::show(-$money['due'])]) : __('milk_bills.message.even')),
        ]));
    }

    /** Name of the month of a day, "ডিসেম্বর ২০২৬". */
    public static function month(string $month): string
    {
        return MilkSheet::monthName($month);
    }
}
