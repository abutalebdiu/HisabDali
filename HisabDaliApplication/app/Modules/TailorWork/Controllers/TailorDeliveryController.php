<?php

namespace App\Modules\TailorWork\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\TailorMeasures\Controllers\Refuses;
use App\Modules\TailorOrders\Models\TailorBill;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorOrders\Support\OrderMoney;
use App\Modules\TailorWork\Requests\DeliverRequest;
use App\Modules\TailorWork\Support\Board;
use App\Modules\TailorWork\Support\Work;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M62.03 Deliveries (/panel/tailor_deliveries): late, today, tomorrow, ready and not collected; handing over with the bill and the money, the receipt, a mistake, and pieces that come back for a fitting. Added by hand (batch 37). */
class TailorDeliveryController extends Controller
{
    use Refuses;

    public function index(): View
    {
        $business = CurrentBusiness::get();
        $groups = Board::groups($business, Board::DELIVERY, delivery: true);

        return view('tailor_work::deliveries', ['groups' => $groups, 'money' => OrderMoney::figuresOf($business, collect($groups)->pluck('orders')->flatten()->unique(fn (TailorOrder $o) => $o->getKey()))]);
    }

    public function give(TailorOrder $tailorOrder): View|RedirectResponse
    {
        $order = $tailorOrder->load(['party', 'lines.garment', 'pieces']);

        if (! $order->isOpen() || ! $order->pieces->contains(fn (TailorPiece $p) => $p->step === TailorPiece::DONE)) {
            return redirect()->route('panel.tailor_orders.show', $order)->with('error', __('tailor_work.errors.none_ready'));
        }

        $business = CurrentBusiness::get();

        return view('tailor_work::give', ['order' => $order, 'money' => OrderMoney::figures($order), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid()]);
    }

    public function store(DeliverRequest $request, TailorOrder $tailorOrder): RedirectResponse
    {
        return $this->doing(function () use ($request, $tailorOrder) {
            $v = $request->validated();
            OrderMoney::deliver($tailorOrder, $v['pieces'] ?? [], ['form_key' => $v['form_key'], 'amount' => $v['paid'] ?? null, 'account_id' => $v['account_id'] ?? null, 'override_reason' => $v['override_reason'] ?? null], (string) $request->user()->getKey());

            return redirect()->route('panel.tailor_orders.show', $tailorOrder)->with('success', __('tailor_work.done.given', ['n' => Display::number(count($v['pieces'] ?? []))]));
        });
    }

    public function receipt(Request $request, TailorBill $tailorBill): View
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5');
        $order = $tailorBill->order->load(['party', 'pieces', 'operation']);

        return view('tailor_work::receipt', ['layout' => $layout, 'paper' => $paper, 'title' => __('tailor_work.receipt.title', [], $layout['language']), 'docNumber' => (string) ($tailorBill->voucher?->number ?? $order->serial), 'docDate' => PrintLayout::num($layout, $tailorBill->billed_on->format('d-m-Y')), 'bill' => $tailorBill->load(['voucher', 'given.line.garment']), 'order' => $order, 'money' => OrderMoney::figures($order)]);
    }

    public function undo(Request $request, TailorBill $tailorBill): RedirectResponse
    {
        return $this->doing(function () use ($request, $tailorBill) {
            OrderMoney::undo($tailorBill, is_string($request->input('reason')) ? mb_substr((string) $request->input('reason'), 0, 200) : '', (string) $request->user()->getKey());

            return redirect()->route('panel.tailor_orders.show', $tailorBill->order_id)->with('success', __('tailor_work.done.undone'));
        });
    }

    public function fitting(Request $request, TailorPiece $tailorPiece): RedirectResponse
    {
        return $this->doing(function () use ($request, $tailorPiece) {
            Work::fitting($tailorPiece, is_string($request->input('what')) ? (string) $request->input('what') : null, (string) $request->user()->getKey());

            return redirect()->route('panel.tailor_orders.show', $tailorPiece->order_id)->with('success', __('tailor_work.done.fitting', ['tag' => $tailorPiece->tagText()]));
        });
    }
}
