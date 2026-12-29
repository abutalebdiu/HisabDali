<?php

namespace App\Modules\FurnitureOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Requests\FurnitureStepRequest;
use App\Modules\FurnitureOrders\Support\FurnitureMoney;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M71.01 The money of an order for furniture: taken, the bill with or without delivery, calling off, money that is over. Written by hand (batch 42): each page is a step of an order, none is a list with a form. */
class FurnitureMoneyController extends Controller
{
    use RefusesFurniture;

    public function pay(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            $voucher = FurnitureMoney::take($furnitureOrder, $request->values(), (string) $request->user()->getKey());

            return $this->to($furnitureOrder, __('furniture_orders.done.paid', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function billForm(FurnitureOrder $furnitureOrder): View|RedirectResponse
    {
        return $furnitureOrder->isOpen() && ! $furnitureOrder->isBilled() ? view('furniture_orders::bill', $this->page($furnitureOrder)) : redirect()->route('panel.furniture_orders.show', $furnitureOrder);
    }

    public function bill(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            // Money taken with it needs its own permission.
            $order = FurnitureMoney::bill($furnitureOrder, (Access::allows('commerce.furniture.money.take') ? [] : ['amount' => null]) + $request->values(), (string) $request->user()->getKey());

            return $this->to($order, __('furniture_orders.done.'.($order->state === FurnitureOrder::DELIVERED ? 'billed_delivered' : 'billed')));
        });
    }

    public function unbill(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            FurnitureMoney::undoBill($furnitureOrder, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($furnitureOrder, __('furniture_orders.done.unbilled'));
        });
    }

    public function cancelForm(FurnitureOrder $furnitureOrder): View|RedirectResponse
    {
        return $furnitureOrder->isOpen() && ! $furnitureOrder->isBilled() ? view('furniture_orders::cancel', $this->page($furnitureOrder)) : redirect()->route('panel.furniture_orders.show', $furnitureOrder);
    }

    public function cancel(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            FurnitureMoney::callOff($furnitureOrder, $request->values(), (string) $request->user()->getKey());

            return $this->to($furnitureOrder, __('furniture_orders.done.cancelled'));
        });
    }

    /** Money that is over: given back, or kept. */
    public function settle(FurnitureStepRequest $request, FurnitureOrder $furnitureOrder): Response
    {
        return $this->doing(function () use ($request, $furnitureOrder) {
            $v = $request->values();
            $keep = ! empty($v['stay']);
            FurnitureMoney::settleOver($furnitureOrder, $v['back_paisa'], $keep, $v['account_id'] ?? null, (string) $request->user()->getKey(), $v['form_key']);

            return $this->to($furnitureOrder, __('furniture_orders.done.'.($keep ? 'kept' : 'back')));
        });
    }

    private function to(FurnitureOrder $order, string $words): RedirectResponse
    {
        return redirect()->route('panel.furniture_orders.show', $order)->with('success', $words);
    }

    /** @return array<string, mixed> */
    private function page(FurnitureOrder $order): array
    {
        $business = CurrentBusiness::get();

        return ['order' => $order->load(['operation', 'party', 'pieces']), 'money' => FurnitureMoney::figures($order), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key()];
    }
}
