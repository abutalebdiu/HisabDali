<?php

namespace App\Modules\ShopOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M17.07 What HisabDali's admins watch: goods that should have reached the
 * buyer by now, orders nobody answered or packed in time, returns without
 * an answer. The buyer's mobile is masked and the address never shown.
 * Added by hand (batch 13).
 */
class AdminOrderController extends Controller
{
    public const TABS = ['overdue', 'late', 'returns', 'all'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : 'overdue';

        return view('shop_orders::admin.index', [
            'orders' => $this->of($tab)
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->whereRaw('lower(seller_orders.number) like ?', [$like = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($search)), '%_\\').'%'])
                    ->orWhereHas('shopOrder', fn (Builder $o) => $o->whereRaw('lower(number) like ?', [$like]))
                    ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%']))))
                ->with(['business', 'shopOrder'])->orderBy('placed_at', $tab === 'all' ? 'desc' : 'asc')->orderBy('id')
                ->paginate((int) config('hisabdali.shop_orders.per_page'))->withQueryString(),
            'search' => $search,
            'tab' => $tab,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all(),
        ]);
    }

    private function of(string $tab): Builder
    {
        $orders = SellerOrder::query()->withoutGlobalScope('business');
        $wait = now()->subHours((int) ShopRules::get('answer_hours'));

        return match ($tab) {
            'overdue' => $orders->where('state', SellerOrder::HANDED_OVER)->where('deliver_by', '<=', now()),
            'late' => $orders->where(fn (Builder $q) => $q
                ->where(fn (Builder $n) => $n->where('state', SellerOrder::NEW)->where('placed_at', '<=', $wait))
                ->orWhere(fn (Builder $n) => $n->where('state', SellerOrder::ACCEPTED)->where('ready_by', '<=', now()))
                ->orWhere(fn (Builder $n) => $n->where('state', SellerOrder::PACKED)->where('deliver_by', '<=', now()))),
            'returns' => $orders->whereIn('id', OrderReturn::query()->withoutGlobalScope('business')->select('seller_order_id')->where('state', OrderReturn::ASKED)->where('asked_at', '<=', $wait)),
            default => $orders,
        };
    }
}
