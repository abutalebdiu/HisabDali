<?php

namespace App\Modules\FactoryOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\FactoryBoms\Support\Boms;
use App\Modules\FactoryGoods\Controllers\FactoryRefuses;
use App\Modules\FactoryGoods\Models\FactoryGood;
use App\Modules\FactoryGoods\Support\FactoryBook;
use App\Modules\FactoryGoods\Support\FactorySettings;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\FactoryOrders\Requests\FactoryRunRequest;
use App\Modules\FactoryOrders\Support\FactoryRuns;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockSettings;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M70.02 "কত তৈরি হলো" for one order: the form, with the materials when they are asked for or when no list stands, writing and taking back. FactoryRuns does the work. Added by hand (batch 41). */
class FactoryRunController extends Controller
{
    use FactoryRefuses;

    public function create(Request $request, string $order): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $row = Orders::find($b, $order);

        if (! $row->isOpen()) {
            return redirect()->route('panel.factory_orders.show', $row)->with('error', __('factory_orders.errors.closed'));
        }

        $sees = FactorySettings::seesBom();
        $hasList = $row->lines->isNotEmpty();
        $good = $this->milli($request, 'good');
        $pieces = $good + $this->milli($request, 'spoilt');
        // Who may not read lists sees no figure of one; without a list everybody writes what was used.
        $lined = ! $hasList || ($sees && ($request->query('look') === '1' || old('lined') === '1'));
        $have = $lined && $hasList && $pieces > 0 ? Orders::materials($row, $pieces) : [];
        $goods = Boms::materials($b, (string) $row->item_id);
        $stores = Stores::options($b, false);
        $w = fn (string $k) => is_string($v = $request->query($k)) ? mb_substr($v, 0, 200) : null;
        $left = is_array($request->query('leftover')) ? array_filter($request->query('leftover'), is_string(...)) : [];

        return view('factory_orders::factory_orders.made', [
            'order' => $row, 'made' => Orders::made($row), 'day' => $w('day') ?? FactorySettings::today(), 'today' => FactorySettings::today(), 'typed' => ['good' => $w('good'), 'spoilt' => $w('spoilt'), 'spoilt_reason' => $w('spoilt_reason'), 'note' => $w('note'), 'store_out_id' => $w('store_out_id'), 'store_in_id' => $w('store_in_id'), 'leftover' => $left],
            'lined' => $lined, 'hasList' => $hasList, 'sees' => $sees, 'have' => array_map(fn (array $l) => ['item_id' => (string) $l['item']->getKey(), 'qty' => $l['qty'], 'unit_id' => $l['unit_id']], $have),
            'short' => $sees ? $this->short($b, $have, $w('store_out_id')) : [], 'mayShort' => StockSettings::allowsNegative($b),
            'materials' => $goods->mapWithKeys(fn (FactoryGood $g) => [(string) $g->item_id => $g->item->name])->all() + ($sees ? $row->lines->mapWithKeys(fn ($l) => [(string) $l->item_id => (string) $l->item->name])->all() : []), 'units' => Boms::units($b, $goods),
            'leftovers' => FactoryBook::query($b)->where('factory_goods.item_id', '!=', $row->item_id)->get()->mapWithKeys(fn (FactoryGood $g) => [(string) $g->item_id => $g->item->name.' ('.$g->item->unitSymbol().')'])->all(),
            'stores' => count($stores) > 1 ? $stores : [], 'mainStore' => (string) Stores::ensureDefault($b)->getKey(), 'free' => (int) FactorySettings::get('free_rows'), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(FactoryRunRequest $request, string $order): RedirectResponse
    {
        $row = Orders::find(CurrentBusiness::get(), $order);

        // Asked for, and this person may read the list: first the page with the materials.
        if ($request->validated('look') && $row->isOpen() && FactorySettings::seesBom() && $row->lines->isNotEmpty()) {
            return redirect()->route('panel.factory_orders.made', ['order' => $row] + $request->forLook());
        }

        return $this->doing(function () use ($request, $row) {
            $run = FactoryRuns::write($row, $request->written(), (string) $request->user()->getKey());
            $over = Orders::made($row)['good'] - $row->milli();

            return redirect()->route('panel.factory_orders.show', $run->order_id)->with('success', __('factory_orders.made_ok').($over > 0 ? ' '.__('factory_orders.over_now') : ''));
        });
    }

    public function undo(UndoTradeRequest $request, string $order, string $run): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        $row = FactoryRun::query()->withoutGlobalScope('business')->where('business_id', CurrentBusiness::id())->where('order_id', $order)->findOrFail($run);

        return $this->doing(function () use ($request, $row) {
            FactoryRuns::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.factory_orders.show', $row->order_id)->with('success', __('factory_orders.undone_ok'));
        });
    }

    // ------------------------------------------------------------------ steps

    /** A quantity of the address, thousandths; 0 when it is none. */
    private function milli(Request $request, string $key): int
    {
        $n = is_string($v = $request->query($key)) ? BanglaInput::number($v) : null;

        return is_string($n) && preg_match('/^\d+(\.\d*)?$/D', $n) === 1 && $n <= FactorySettings::get('qty_max') ? Num::parse((string) $n, Num::QTY) : 0;
    }

    /** @param list<array<string, mixed>> $lines @return array<string, string> */
    private function short(Business $b, array $lines, ?string $store): array
    {
        $store = $store !== null && Str::isUuid($store) ? $store : (string) Stores::ensureDefault($b)->getKey();
        $have = DB::table('stock_balances')->where('business_id', $b->getKey())->where('stock_location_id', $store)->whereIn('item_id', array_map(fn (array $l) => (string) $l['item']->getKey(), $lines))->pluck('qty_base', 'item_id')->map(fn ($q) => Num::parse((string) $q, Num::QTY))->all();

        return FactoryRuns::short($b, $lines, $have);
    }
}
