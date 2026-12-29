<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Models\Business;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Models\FurnitureOrderPiece;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;

/** M71.01 A quote as a text to copy and send by hand, in the language of the page: what, sizes, prices; no mobile and no address. Added by hand (batch 42). */
final class QuoteText
{
    public static function of(Business $business, FurnitureOrder $order): string
    {
        $asked = FurnitureMoney::asked($order);
        $lines = [(string) $business->name, __('furniture_orders.print.quote').' '.Display::digits($order->code())];

        foreach ($order->pieces as $i => $p) {
            /** @var FurnitureOrderPiece $p */
            $price = $p->price_paisa === null ? (string) __('furniture_orders.no_price') : ($p->qty > 1 ? Display::number($p->qty).' × '.Money::show($p->price_paisa).' = ' : '').Money::show($p->paisa);
            $lines[] = Display::number($i + 1).'. '.implode(' · ', array_filter([$p->what.($p->qty > 1 ? ' ('.Display::number($p->qty).')' : ''), $p->words()], filled(...))).': '.$price;
        }

        $order->discount_paisa > 0 && $lines[] = __('furniture_orders.show.discount').': '.Money::show($order->discount_paisa);
        $asked['vat'] > 0 && $lines[] = __('furniture_orders.show.vat').': '.Money::show($asked['vat']);
        $asked['total'] > 0 && $lines[] = __('furniture_orders.show.total').': '.Money::show($asked['total']);
        $order->valid_until !== null && $lines[] = __('furniture_orders.valid', ['day' => Display::date($order->valid_until)]);

        return implode("\n", $lines);
    }
}
