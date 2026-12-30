<?php

namespace App\Modules\Sales\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Http\RedirectResponse;

/**
 * Choices the sales forms need (items with their units and sale price,
 * buyers, stores) and the one way the controllers turn a refusal into a
 * message on the form.
 */
final class SalesForms
{
    /**
     * Items that can be sold: active goods, produce and services.
     *
     * @return array<string, array{name: string, units: array<string, string>, unit: ?string, rate: string, stocked: bool, kg: bool}>
     */
    public static function itemChoices(Business $business): array
    {
        $out = [];

        $items = Item::query()->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit'])->orderBy('name')->get();
        $units = ItemUnits::forMany($items, $business);
        $typed = PriceNow::lines($business); // batch 51: the price as typed for a ton or a bag

        foreach ($items as $item) {
            $out[(string) $item->id] = [
                'name' => (string) $item->name,
                'units' => $units[(string) $item->id]['units'],
                'unit' => $units[(string) $item->id]['unit'],
                'rate' => $item->sell_price === null ? '' : self::rate((int) PriceNow::sell($item, $units[(string) $item->id]['options'][$units[(string) $item->id]['unit']]['factor'] ?? 1000000, $typed->get((string) $item->id))),
                'stocked' => $item->item_type !== 'service' && (bool) $item->track_stock,
                'kg' => $item->baseUnit?->key === 'kg',
            ];
        }

        return $out;
    }

    /** The product's price of the unit the form begins with (a crop kept by the kilo may begin with মণ), without needless zeros. Batch 47. */
    private static function rate(int $paisa): string
    {
        $taka = Money::toTaka($paisa);

        return str_contains($taka, '.') ? rtrim(rtrim($taka, '0'), '.') : $taka;
    }

    /** The মণ unit id, for the kg-per-maund box (FR-M12.01-03). */
    public static function maundUnitId(): ?string
    {
        $id = Unit::query()->where('key', (string) SalesSettings::get('maund_unit_key'))->value('id');

        return $id === null ? null : (string) $id;
    }

    /**
     * Active parties as choices, customers first, then the rest (a party
     * without the customer role gets it on the first sale, FR-M12.01-04).
     * Only the last digits of a mobile (batch 51); the whole number is typed
     * into parties::partials.find_by_mobile, which asks the server.
     *
     * @return array<string, string>
     */
    public static function partyOptions(?string $keep = null): array
    {
        $parties = Party::query()->pickable($keep)->with('roles')->orderBy('name')->get();
        [$customers, $others] = $parties->partition(fn (Party $p) => in_array('customer', $p->roleKeys(), true));

        return $customers->concat($others)
            ->mapWithKeys(fn (Party $p) => [(string) $p->id => $p->name.($p->village ? ' ('.$p->village.')' : '').$p->mobileHint()])
            ->all();
    }

    /** @return array<string, string> */
    public static function storeOptions(Business $business): array
    {
        return Stores::options($business, withField: false);
    }

    public static function defaultStore(Business $business): string
    {
        return (string) Stores::ensureDefault($business)->id;
    }

    /**
     * Back to the form with the refusal: a SalesException under its field,
     * an engine, posting or stock refusal at the top. Anything else is
     * thrown on.
     */
    public static function refused(\Throwable $e): RedirectResponse
    {
        if ($e instanceof SalesException) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        if ($e instanceof \App\Modules\Vouchers\Support\VoucherException && $e->field()) {
            return back()->withInput()->withErrors([$e->field() => $e->getMessage()])->with('error', $e->getMessage());
        }

        // Batch 37 (M60.04): feed that is out of date may be sold knowingly, with a word.
        if ($e instanceof \App\Modules\ExpiryWatch\Support\ExpiredSaleException && $e->field !== null) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        $message = Vouchers::message($e);

        if ($message === null) {
            throw $e;
        }

        return back()->withInput()->with('error', $message);
    }
}
