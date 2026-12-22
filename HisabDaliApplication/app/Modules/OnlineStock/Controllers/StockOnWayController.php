<?php

namespace App\Modules\OnlineStock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OnlineStock\Models\StockOnWay;
use App\Modules\OnlineStock\Support\OnlineStockSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M09.05 Goods out for delivery, and what became of them (written by OnTheWay). Written by hand (batch 11). */
class StockOnWayController extends Controller
{
    public function index(Request $request): View
    {
        $search = (string) $request->query('q', '');
        $status = in_array($request->query('status'), ['all', ...StockOnWay::STATUSES], true) ? (string) $request->query('status') : StockOnWay::ON_WAY;

        return view('online_stock::stock_on_way.index', [
            'business' => CurrentBusiness::get(),
            'ways' => StockOnWay::query()
                ->with(['item.baseUnit', 'item.packUnit', 'store', 'damageEntry', 'sender'])
                ->search($search)
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->orderByDesc('sent_at')->orderByDesc('id')
                ->paginate((int) OnlineStockSettings::get('per_page'))
                ->withQueryString(),
            'search' => $search,
            'status' => $status,
        ]);
    }
}
