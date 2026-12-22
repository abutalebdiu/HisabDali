<?php

namespace App\Modules\Couriers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\Couriers\Requests\SellerCourierRequest;
use App\Modules\Couriers\Support\CourierException;
use App\Modules\Couriers\Support\Couriers;
use App\Modules\Couriers\Support\SellerAccounts;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M19.04 The courier companies for a seller: what they take, about what they cost, and the seller's own account with those that have a server. Added by hand (batch 17). */
class SellerCourierController extends Controller
{
    public function index(): View
    {
        return view('couriers::panel.couriers', [
            'couriers' => Couriers::active(),
            'accounts' => SellerCourier::query()->get()->keyBy('courier_id'),
        ]);
    }

    public function save(SellerCourierRequest $request, string $courier): RedirectResponse
    {
        $row = $this->find($courier);

        try {
            SellerAccounts::save(CurrentBusiness::get(), $row, $request->switches(), $request->typed(), $request->user()?->getKey());
        } catch (CourierException $e) {
            // The keys are never sent back to the page.
            return $this->back($row)->withInput($request->except('keys'))->withErrors([$row->key.'.'.$e->field => $e->userMessage()]);
        }

        return $this->back($row)->with('success', __('parcel.done.account', ['courier' => $row->label()]));
    }

    public function check(string $courier): RedirectResponse
    {
        $row = $this->find($courier);
        $account = SellerAccounts::of(CurrentBusiness::get(), $row) ?? abort(404);
        SellerAccounts::check($account);

        return $this->back($row)->with($account->check_ok ? 'success' : 'error', $account->check_ok ? __('parcel.done.checked', ['courier' => $row->label()]) : $account->check_note);
    }

    public function forget(string $courier): RedirectResponse
    {
        $row = $this->find($courier);
        SellerAccounts::forget(CurrentBusiness::get(), $row);

        return $this->back($row)->with('success', __('parcel.done.forgot', ['courier' => $row->label()]));
    }

    private function find(string $id): Courier
    {
        $row = Courier::query()->findOrFail($id);
        abort_unless($row->hasServer(), 404);

        return $row;
    }

    private function back(Courier $courier): RedirectResponse
    {
        return redirect()->to(route('panel.seller_couriers.index').'#'.$courier->key);
    }
}
