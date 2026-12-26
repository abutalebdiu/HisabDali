<?php

namespace App\Modules\TailorOrders\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorMeasures\Models\TailorMeasure;
use App\Modules\TailorMeasures\Support\Figures;
use App\Modules\TailorMeasures\Support\Garments;
use App\Modules\TailorMeasures\Support\Measures;
use App\Modules\TailorMeasures\Support\TailorSettings;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M62.02 What the page for a new order shows and starts with. The last measurements are only in it for who may see them. Reads only. Added by hand (batch 37). */
final class OrderForm
{
    private const ROWS = 3;

    /** @return array<string, mixed> */
    public static function data(Business $business, ?Party $party, int $more = 0): array
    {
        $garments = Garments::of($business);
        $see = Access::allows('commerce.tailoring.measure.view');
        $write = $see && Access::allows('commerce.tailoring.measure.manage');
        $last = $party === null ? collect() : Measures::latest($business, (string) $party->getKey());
        $most = (int) TailorSettings::get('lines_max');
        $cloths = collect(SalesForms::itemChoices($business))->filter(fn (array $i) => $i['stocked']);

        return [
            'garments' => $garments, 'rows' => min($most, self::ROWS + $more), 'ownPrice' => Access::allows('commerce.tailoring.order.manage'), 'write' => $write,
            'cloths' => $cloths->map(fn (array $i) => $i['name'].' · '.($i['rate'] === '' ? __('tailor_orders.form.no_rate') : '৳'.Display::number($i['rate']).' / '.($i['units'][$i['unit']] ?? '')))->all(),
            // For the sum of the script: what the shop's cloth costs when no other price is typed.
            'rates' => $cloths->map(fn (array $i) => $i['rate'])->all(),
            // For the script: charge, days and boxes of each kind of clothes, and the last figures of this customer by "garment|for whom".
            'kinds' => $garments->mapWithKeys(fn (TailorGarment $g) => [(string) $g->getKey() => ['wage' => $g->wage_paisa, 'days' => $g->days, 'places' => $write ? $g->places() : []]])->all(),
            'last' => $write ? $last->map(fn (TailorMeasure $m) => Figures::typed($m->figures) + ['_sit' => (string) ($m->figures['sit'] ?? ''), '_day' => Display::date($m->measured_on)])->all() : [],
            // Who may not see figures is told that the last ones will be used.
            'has' => $last->map(fn (TailorMeasure $m) => $m->garment?->label().' ('.$m->who().')')->values()->all(),
            'people' => $last->pluck('for_whom')->filter()->unique()->values()->all(),
            'busy' => collect(Orders::dueDays($business, 21))->take(10)->map(fn (int $n, string $day) => Display::date(CarbonImmutable::parse($day)).': '.Display::number($n))->values()->all(),
        ];
    }

    /** What an order says in words, to send from the own phone: no measurements, no mobile. */
    public static function words(Business $business, \App\Modules\TailorOrders\Models\TailorOrder $order, array $money): string
    {
        $t = fn (string $key, array $v = []) => (string) __('tailor_orders.words.'.$key, $v);

        return implode("\n", array_filter([
            $business->name, $t('order', ['n' => $order->number(), 'name' => $order->name()]),
            ...$order->lines->map(fn ($l) => $l->label().' × '.Display::number($l->pieces).': '.Money::show($l->amountPaisa()))->all(),
            $money['cloth'] > 0 ? $t('cloth', ['sum' => Money::show($money['cloth'])]) : null,
            $order->urgent_paisa > 0 ? $t('urgent', ['sum' => Money::show($order->urgent_paisa)]) : null,
            $order->discount_paisa > 0 ? $t('discount', ['sum' => Money::show($order->discount_paisa)]) : null,
            $t('total', ['sum' => Money::show($money['total'])]), $money['paid'] > 0 ? $t('paid', ['sum' => Money::show($money['paid'])]) : null, $t('due', ['sum' => Money::show($money['due'])]),
            $order->trial_on ? $t('trial', ['day' => Display::date($order->trial_on)]) : null, $t('delivery', ['day' => Display::date($order->due_on)]),
        ]));
    }
}
