<?php

namespace App\Modules\SalonBills\Support;

use App\Models\Business;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Models\SalonBillLine;
use App\Modules\SalonPackages\Models\SalonPackageLine;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\SalonPackages\Support\Cards;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Modules\Stock\Models\StockBalance;
use App\Support\Display;

/** M42.03 What the bill page shows and starts with. Reads only. Added by hand (batch 26). */
final class BillForm
{
    /** Rows of services, and of goods, on one bill. */
    public const ROWS = 12;

    /** @return array<string, mixed> */
    public static function data(Business $business, ?Appointment $visit, ?Party $party, string $userId): array
    {
        PosOutlets::ensureDefault($business, $userId);
        $outlets = PosOutlets::forUser($business, $userId);
        $outlet = PosOutlets::last($business, $userId) ?? $outlets->first();
        $party ??= $visit?->party;
        $usable = $party === null ? collect() : Packages::usable($business, (string) $party->getKey());
        $services = Services::active($business);

        return [
            'visit' => $visit, 'party' => $party, 'start' => $visit === null ? [] : self::start($visit, $usable->all()),
            'usable' => $usable, 'card' => $party === null ? null : Cards::open($business, (string) $party->getKey()), 'term' => $party === null ? null : Cards::termFor($business, (string) $party->getKey()),
            'services' => $services->groupBy('kind'), 'prices' => $services->mapWithKeys(fn (SalonService $s) => [(string) $s->getKey() => $s->price_paisa === null ? '' : Display::money(Money::toTaka($s->price_paisa))])->all(),
            'staff' => Staff::active($business)->mapWithKeys(fn ($s) => [(string) $s->getKey() => $s->name])->all(),
            'goods' => $outlet === null ? [] : self::goods($business, (string) $outlet->stock_location_id),
            'outlets' => $outlets->mapWithKeys(fn ($o) => [(string) $o->getKey() => $o->name])->all(), 'outletId' => $outlet?->getKey(),
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) ($outlet?->payment_account_id ?? SalesBook::cashAccountId($business)),
        ];
    }

    /** The figures of a tried bill for the page (kept in the session for one page only). @return array<string, mixed> */
    public static function figures(SalonBill $bill): array
    {
        return [
            'lines' => $bill->lines->map(fn (SalonBillLine $l) => [
                'name' => $l->name, 'staff' => $l->staff?->name, 'qty' => (float) $l->qty === 1.0 ? null : (string) $l->qty, 'net' => $l->net_paisa + $l->vat_paisa, 'price' => $l->price_paisa, 'off' => $l->discount_paisa, 'card' => $l->card_paisa, 'package' => $l->package?->label(),
            ])->all(),
            'discount' => $bill->discount_paisa, 'card' => $bill->card_paisa, 'vat' => $bill->vat_paisa, 'total' => $bill->total_paisa, 'package' => $bill->package_paisa, 'to_pay' => $bill->total_paisa - $bill->package_paisa,
        ];
    }

    /**
     * Rows of a visit; where the customer has the service in a package, that
     * is proposed (once for every use that is left).
     *
     * @param  list<SalonPackageLine>  $usable
     * @return list<array<string, ?string>>
     */
    private static function start(Appointment $visit, array $usable): array
    {
        $left = [];

        return array_map(function (array $row) use ($usable, &$left) {
            $what = $row['service_id'];

            foreach ($usable as $line) {
                $id = (string) $line->getKey();

                if ((string) $line->service_id === $what && ($left[$id] ??= $line->left()) > 0) {
                    $left[$id]--;
                    $what = 'p:'.$id;
                    break;
                }
            }

            return ['what' => $what, 'staff_id' => $row['staff_id'], 'line_id' => $row['line_id'], 'price' => $row['price_paisa'] === null || str_starts_with($what, 'p:') ? null : Money::toTaka((int) $row['price_paisa'])];
        }, Visits::toBill($visit));
    }

    /** Goods with their price and what is in the store. @return array<string, string> */
    private static function goods(Business $business, string $store): array
    {
        $have = StockBalance::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('stock_location_id', $store)->pluck('qty_base', 'item_id');

        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->with('baseUnit')->orderBy('name')->get()
            ->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name.($i->sell_price === null ? '' : ' · '.Money::show(Money::toPaisa((string) $i->sell_price))).($i->track_stock ? ' · '.__('salon_bills.in_stock', ['qty' => Display::quantity((string) ($have[$i->getKey()] ?? '0'))]) : '')])->all();
    }

    /** People found by a piece of the name or the number, for the box on top of the page. @return array<string, string> */
    public static function found(Business $business, string $term): array
    {
        return Buyers::search($business, $term)->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all();
    }
}
