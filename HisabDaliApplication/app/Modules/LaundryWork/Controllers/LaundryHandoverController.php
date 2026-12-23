<?php

namespace App\Modules\LaundryWork\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryTrips\Models\LaundryTrip;
use App\Modules\LaundryTrips\Support\Trips;
use App\Modules\LaundryWork\Requests\HandoverRequest;
use App\Modules\LaundryWork\Support\Work;
use App\Modules\LaundryWork\Support\WorkException;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M43.03 Handing clothes over at the counter, with the bill and the money in the same press. Added by hand (batch 27). */
class LaundryHandoverController extends Controller
{
    use Refuses;

    public function create(LaundryOrder $order): View|RedirectResponse
    {
        if (! in_array($order->state, [LaundryOrder::PLANNED, LaundryOrder::ACTIVE, LaundryOrder::READY, LaundryOrder::DELIVERED], true)) {
            return redirect()->route('panel.laundry_work.show', $order)->with('error', __('laundry_work.errors.cancelled'));
        }

        $business = CurrentBusiness::get();
        $order->load(['operation', 'party', 'pieces.garment', 'pieces.line.garment', 'pieces.line.work', 'lines.garment', 'lines.work']);
        $figures = Bills::figures($order);

        return view('laundry_work::work.give', [
            'order' => $order, 'figures' => $figures, 'key' => (string) old('form_key', Str::uuid()), 'credit' => $figures['billed'] ? 0 : Bills::credit($business, $order->party_id),
            // Somebody is to bring it: said here, so nobody goes for nothing.
            'trip' => Trips::query($business)->where('order_id', $order->getKey())->where('kind', LaundryTrip::BRING)->whereIn('state', LaundryTrip::OPEN)->first(),
            'takes' => Access::allows('service.laundry.bill.create'), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business),
        ]);
    }

    public function store(HandoverRequest $request, LaundryOrder $order): RedirectResponse
    {
        return $this->doing(function () use ($request, $order) {
            $by = (string) $request->user()->getKey();

            $made = DB::transaction(function () use ($request, $order, $by) {
                $money = $request->money();

                if ($money === null && ! Bills::figures($order)['billed']) {
                    throw new WorkException('no_bill_right', [], 'pieces');
                }

                $made = $money === null ? null : Bills::take($order, $money['payments'], $by, $money['more']);
                Work::give($order, array_values((array) $request->validated('pieces')), ['person' => $request->validated('person'), 'form_key' => $request->validated('form_key')], $by);

                return $made;
            });

            $change = $made instanceof Voucher ? (int) $made->metaValue('laundry_change_paisa', 0) : (int) ($made->change_paisa ?? 0);
            $fresh = $order->fresh();
            $words = __($fresh->state === LaundryOrder::DELIVERED ? 'laundry_work.done.given_all' : 'laundry_work.done.given', ['order' => LaundryWorkController::called($fresh)]);

            return redirect()->route('panel.laundry_work.show', $order)->with('success', $words.($change > 0 ? ' '.__('pos.change_line', ['change' => Money::show($change)]) : ''));
        }, route('panel.laundry_work.give', $order));
    }
}
