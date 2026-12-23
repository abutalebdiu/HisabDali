<?php

namespace App\Modules\LaundryBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Receivables\Support\ReceivablesSettings;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Requests\VoucherReverseRequest;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M43.05 What waits: orders without a bill, customers who owe (read from the book of dues, M13.04), advances that are left. Added by hand (batch 27). */
class LaundryDuesController extends Controller
{
    use SaysNo;

    public function waiting(): View
    {
        $business = CurrentBusiness::get();
        $orders = Bills::waiting($business)->with('party:id,name')->orderBy('due_on')->orderBy('serial')->paginate((int) LaundrySettings::get('per_page'));

        return view('laundry_bills::waiting', ['orders' => $orders, 'figures' => Bills::figuresOf($business, $orders)]);
    }

    public function dues(): View
    {
        $business = CurrentBusiness::get();
        $ours = LaundryOrder::query()->whereNotNull('party_id')->distinct()->pluck('party_id')->map(fn ($id) => (string) $id)->flip();
        $rows = array_values(array_filter(DuesBook::rows((string) $business->getKey(), Bills::today()), fn ($r) => $r['side'] === DuesBook::RECEIVE && $r['group'] === 'customer' && $ours->has($r['party_id'])));
        usort($rows, fn ($a, $b) => $b['amount'] <=> $a['amount']);
        $buckets = array_fill_keys(DuesBook::BUCKETS, 0);

        foreach ($rows as $row) {
            foreach ($row['buckets'] as $key => $sum) {
                $buckets[$key] += $sum;
            }
        }

        return view('laundry_bills::dues', ['rows' => array_slice($rows, 0, 200), 'total' => array_sum(array_column($rows, 'amount')), 'buckets' => $buckets, 'ages' => ReceivablesSettings::ageing()]);
    }

    public function advances(): View
    {
        $business = CurrentBusiness::get();
        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'collection')->where('status', Voucher::POSTED)->whereRaw("meta->>'laundry_order_id' IS NOT NULL")
            ->whereRaw("meta->>'laundry_credit' = 'true'")->whereRaw("total_paisa > coalesce((select sum((a->>'amount_paisa')::bigint) from jsonb_array_elements(meta->'allocations') a), 0)")->orderByDesc('created_at')->limit(200)->get()->groupBy(fn (Voucher $v) => (string) $v->metaValue('laundry_order_id'));
        $orders = LaundryOrder::query()->whereIn('id', $paid->keys())->with('party:id,name')->orderByDesc('serial')->get();

        return view('laundry_bills::advances', ['orders' => $orders, 'left' => $paid->map(fn ($g) => Bills::free($g)), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business)]);
    }

    public function back(VoucherReverseRequest $request, LaundryOrder $order): RedirectResponse
    {
        return $this->trying(function () use ($request, $order) {
            $sum = Bills::giveBack($order, (string) $request->validated('reason'), (string) $request->user()->getKey(), Str::isUuid($account = $request->input('account_id')) ? (string) $account : null);

            return redirect()->route('panel.laundry_bills.advances')->with('success', __('laundry_bills.done.back', ['sum' => Money::show($sum)]));
        });
    }
}
