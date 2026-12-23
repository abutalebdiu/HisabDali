<?php

namespace App\Modules\LaundryOrders\Support;

use App\Models\Business;
use App\Modules\LaundryOrders\Models\LaundryLine;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\LaundryPrices\Support\Catalog;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\Prices;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\Vat\Support\VatBook;
use App\Support\Access\Access;
use App\Support\Display;

/** M43.01 What the page for taking in clothes shows and starts with. Reads only. Added by hand (batch 27). */
final class OrderForm
{
    /** Rows on the page at first (few: every row carries the whole list); the script adds single ones, without it "more rows" adds MORE. */
    private const ROWS = 6;

    private const MORE = 8;

    /**
     * @param  list<array<string, mixed>>  $filled  rows to start with
     * @return array<string, mixed>
     */
    public static function data(Business $business, array $filled = [], int $more = 0): array
    {
        $prices = Prices::table($business);
        $works = Catalog::works($business);
        [$groups, $list, $due] = [[], [], []];

        foreach ($works as $work) {
            $due[(string) $work->getKey()] = Orders::proposeDue($business, [$work]);
        }

        foreach (Catalog::garments($business) as $garment) {
            foreach ($works->reject(fn (LaundryWork $w) => $w->byKilo()) as $work) {
                if (($paisa = $prices[(string) $work->getKey()][(string) $garment->getKey()] ?? null) !== null) {
                    $groups[$garment->label()][$garment->getKey().':'.$work->getKey()] = $garment->label().', '.$work->label().' · '.Money::show($paisa);
                    $list[$garment->getKey().':'.$work->getKey()] = $paisa;
                }
            }
        }

        foreach ($works->filter(fn (LaundryWork $w) => $w->byKilo()) as $work) {
            if (($paisa = $prices[(string) $work->getKey()][''] ?? null) !== null) {
                $groups[__('laundry_orders.form.by_kilo')][':'.$work->getKey()] = $work->label().' · '.__('laundry_orders.form.per_kilo', ['price' => Money::show($paisa)]);
                $list[':'.$work->getKey()] = $paisa;
            }
        }

        return ['groups' => $groups, 'prices' => $list, 'dueBy' => $due, 'rows' => min((int) LaundrySettings::get('lines_max'), max(self::ROWS, count($filled) + 2) + $more * self::MORE), 'start' => $filled, 'most' => (int) LaundrySettings::get('lines_max'),
            'hasRules' => Prices::rules($business) !== [], 'vat' => VatBook::enabled($business), 'ownPrice' => Access::allows('service.laundry.price.manage')];
    }

    /** The lines of an old order as rows, where the work is still offered; prices are those of today. @return list<array<string, mixed>> */
    public static function like(Business $business, LaundryOrder $order): array
    {
        $prices = Prices::table($business);

        return $order->lines->filter(fn (LaundryLine $l) => isset($prices[(string) $l->work_id][$l->unit === LaundryWork::KG ? '' : (string) $l->garment_id]))->map(fn (LaundryLine $l) => [
            'what' => ($l->unit === LaundryWork::KG ? '' : $l->garment_id).':'.$l->work_id, 'qty' => rtrim(rtrim((string) $l->qty, '0'), '.'), 'pieces' => $l->unit === LaundryWork::KG ? $l->pieces : null,
        ])->values()->all();
    }

    /** Customers found by a piece of the name or the number. @return array<string, string> */
    public static function found(Business $business, string $words): array
    {
        return Buyers::search($business, $words)->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all();
    }

    /** What it comes to, for the page (kept in the session for one page). @param array<string, mixed> $sum as Orders::figures() @return array<string, mixed> */
    public static function shown(array $sum, string $dueOn, ?string $dueTime): array
    {
        return ['lines' => array_map(fn (array $l) => ['name' => app()->getLocale() === 'en' ? implode(', ', array_filter([$l['garment']?->label(), $l['work']->label()])) : $l['name'], 'qty' => $l['work']->byKilo() ? __('laundry_orders.kilo_pieces', ['kg' => Display::quantity($l['qty']), 'n' => Display::number($l['pieces'])]) : __('laundry_orders.n_pieces', ['n' => Display::quantity($l['qty'])]), 'amount' => $l['amount']], $sum['lines'])]
            + ['due_on' => $dueOn, 'due_time' => $dueTime] + array_intersect_key($sum, array_flip(['goods', 'pieces', 'express', 'express_paisa', 'express_name', 'carry', 'discount', 'total']));
    }
}
