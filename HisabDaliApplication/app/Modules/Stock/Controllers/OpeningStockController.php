<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Stock\Requests\OpeningStockRequest;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockSettings;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M09.01 Opening stock form (FR-M09.01-03): several lines, each item,
 * store, quantity in a unit and price per unit. Asks first for
 * MSG-M09.01-06 (entered before) and MSG-M09.01-07 (zero price). Written by
 * hand (batch 3).
 */
class OpeningStockController extends Controller
{
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $max = (int) StockSettings::get('max_opening_lines');
        $rows = min($max, max(3, (int) $request->query('rows', 5), count((array) old('lines', []))));

        return view('stock::opening.create', [
            'rows' => $rows,
            'max' => $max,
            'items' => self::itemChoices($business),
            'stores' => Stores::options($business),
            'defaultStore' => Stores::ensureDefault($business)->id,
            'preset' => (string) $request->query('item', ''),
            'warnings' => session('opening_warnings'),
        ]);
    }

    public function store(OpeningStockRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $lines = $request->validated('lines');
        $warnings = OpeningStock::warnings($business, $lines);

        if (($warnings['duplicates'] !== [] && ! $request->boolean('confirm_duplicate'))
            || ($warnings['zero'] !== [] && ! $request->boolean('confirm_zero'))) {
            return back()->withInput()->with('opening_warnings', $warnings);
        }

        try {
            $entry = OpeningStock::create($business, $lines, $request->validated('entry_date'), $request->validated('notes'));
        } catch (StockException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        } catch (PostingException $e) {
            return back()->withInput()->with('error', $e->message());
        }

        return redirect()->route('panel.stock.paper', $entry)->with('success', __('stock.opening.saved', [
            'n' => Display::number(count($lines)),
            'amount' => Display::money(Num::taka($entry->total_paisa)),
        ]));
    }

    /**
     * Items that keep stock, with their units for the form's script:
     * id => ['name', 'units' => [unit id => label], 'factors' => [unit id => millionths of the base unit],
     * 'unit' => default unit id, 'rate' => buying price of that unit (batch 47)].
     */
    public static function itemChoices($business): array
    {
        $out = [];

        $items = Item::query()->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->with(['baseUnit', 'packUnit'])->orderBy('name')->get();
        $units = ItemUnits::forMany($items, $business);

        foreach ($items as $item) {
            $out[$item->id] = [
                'name' => $item->name,
                'units' => $units[(string) $item->id]['units'],
                'factors' => $factors = array_map(fn (array $o) => $o['factor'], $units[(string) $item->id]['options']),
                'unit' => $unit = $units[(string) $item->id]['unit'],
                'rate' => $item->buy_price === null ? '' : rtrim(rtrim(Num::format(Num::mulDiv(Num::parse((string) $item->buy_price, Num::RATE), $factors[$unit] ?? 1000000, 1000000), Num::RATE), '0'), '.'),
            ];
        }

        return $out;
    }
}
