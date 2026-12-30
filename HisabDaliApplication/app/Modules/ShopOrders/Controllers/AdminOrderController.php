<?php

namespace App\Modules\ShopOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Requests\AdminCallOffRequest;
use App\Modules\ShopOrders\Support\AdminOrders;
use App\Support\Audit\Audit;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M24.07 Every shop's online orders for HisabDali: the late ones first
 * (M17.07, batch 13), all of them with filters, sums and CSV, one order with
 * its money, and calling off one that was not sent yet (batch 15). The
 * buyer's mobile is masked and the address never shown.
 */
class AdminOrderController extends Controller
{
    public function index(Request $request): View
    {
        $filters = AdminOrders::read($request);
        $orders = $filters->query()->with(['business', 'shopOrder'])->orderBy('placed_at', $filters->tab === 'all' ? 'desc' : 'asc')->orderBy('id')
            ->paginate((int) config('hisabdali.shop_orders.per_page'))->withQueryString();

        return view('shop_orders::admin.index', [
            'filters' => $filters,
            'orders' => $orders,
            'totals' => $filters->totals(),
            'commission' => AdminOrders::commissionOf($orders->pluck('id')->map(strval(...))->all()),
            'seller' => $filters->seller === null ? null : Business::query()->find($filters->seller),
            'districts' => array_map(SampleCatalog::t(...), Locations::districts()),
            'counts' => collect(AdminOrders::TABS)->mapWithKeys(fn (string $t) => [$t => $filters->query($t)->count()])->all(),
        ]);
    }

    /** One seller's part of an order, by its number. */
    public function show(string $sellerOrder): View
    {
        $order = $this->find($sellerOrder);

        return view('shop_orders::admin.show', [
            'order' => $order,
            'others' => $order->shop_order_id === null ? collect() : SellerOrder::query()->withoutGlobalScope('business')->where('shop_order_id', $order->shop_order_id)->whereKeyNot($order->getKey())->with('business')->orderBy('number')->get(),
            'cod' => CodRecords::of($order),
            'entries' => SellerLedgerEntry::query()->where('seller_order_id', $order->getKey())->orderBy('entry_no')->get(),
            'account' => SellerLedger::account((string) $order->business_id),
            'returns' => OrderReturns::of($order),
            'complaints' => Complaints::of($order),
        ]);
    }

    /** HisabDali calls off an order that was not sent yet: the goods are free again and both sides hear why. */
    public function callOff(AdminCallOffRequest $request, string $sellerOrder): RedirectResponse
    {
        $order = $this->find($sellerOrder);
        $reason = (string) $request->validated('reason');
        $to = redirect()->route('admin.shop_orders.show', $order->number);

        try {
            DB::transaction(function () use ($order, $reason, $request) {
                SellerOrders::cancel($order->business, $order, (string) __('shop_order.admin.called_off', ['reason' => $reason], 'bn'), (string) $request->user('admin')->getKey(), 'system');
                Audit::record('platform.shop_order.called_off', $order, summary: __('shop_order.audit.called_off', ['number' => $order->number], 'bn'),
                    meta: ['reason' => $reason], business: (string) $order->business_id);
            });
        } catch (SellerOrderException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('shop_order.admin.done', ['number' => $order->number]));
    }

    /** The filtered list, oldest first. UTF-8 with BOM so spreadsheet apps read Bangla. */
    public function export(Request $request): StreamedResponse
    {
        $filters = AdminOrders::read($request);
        Audit::record('platform.shop_order.exported', null, summary: __('shop_order.audit.exported', [], 'bn'), meta: ['filters' => $filters->keep() + ['status' => $filters->tab]], business: false);

        return response()->streamDownload(function () use ($filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, array_values((array) __('shop_order.admin.csv')));
            $taka = fn (int $paisa) => number_format($paisa / 100, 2, '.', '');

            $filters->query()->with(['business', 'shopOrder'])->chunkById(500, function ($orders) use ($out, $taka) {
                $commission = AdminOrders::commissionOf($orders->pluck('id')->map(strval(...))->all());

                foreach ($orders as $order) {
                    $district = Locations::district($order->buyer_district);
                    \App\Support\Csv::put($out, array_map(self::cell(...), [
                        $order->number, $order->shopOrder?->number, $order->placed_at?->copy()->timezone('Asia/Dhaka')->format('Y-m-d H:i'), $order->business?->name, $order->buyer_name, $order->maskedMobile(),
                        $district === null ? '' : SampleCatalog::t($district), $order->stateLabel(), __('site.checkout.payments.'.$order->payment_method.'.title'), __('shop_order.admin.money.'.$order->payment_state),
                        $taka($order->items_paisa), $taka($order->vat_paisa), $taka($order->delivery_paisa), $taka($order->total_paisa), $taka($commission[(string) $order->id] ?? 0),
                    ]));
                }
            });
            fclose($out);
        }, 'online-orders-'.now('Asia/Dhaka')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A name that begins like a formula must stay a text in a spreadsheet. */
    private static function cell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) && ! is_numeric($value) ? "'".$value : $value;
    }

    private function find(string $number): SellerOrder
    {
        return SellerOrder::query()->withoutGlobalScope('business')->where('number', $number)->with(['business', 'shopOrder', 'lines.unit', 'steps.user'])->firstOrFail();
    }
}
