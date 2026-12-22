<?php

namespace App\Modules\OnlinePayments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OnlinePayments\Requests\GatewayRequest;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M18.03 The payment gateways (/admin/payment_gateways): keys, agreement, limits, on and off. A key once saved is never shown again. Added by hand (batch 15). */
class GatewayController extends Controller
{
    public function index(): View
    {
        return view('online_payments::admin.gateways', ['gateways' => collect(Gateways::keys())->map(fn (string $k) => Gateways::row($k))]);
    }

    public function edit(string $gateway): View
    {
        abort_unless(in_array($gateway, Gateways::keys(), true), 404);

        return view('online_payments::admin.gateway', ['gateway' => $row = Gateways::row($gateway), 'fields' => (Gateways::DRIVERS[$gateway])::fields(), 'missing' => Gateways::missing($row)]);
    }

    public function update(GatewayRequest $request, string $gateway): RedirectResponse
    {
        try {
            Gateways::save($gateway, $request->columns(), $request->typedKeys(), (string) $request->validated('change_reason'), $request->user('admin')?->getKey());
        } catch (OnlinePaymentException $e) {
            // The keys are never sent back to the page.
            return redirect()->route('admin.payment_gateways.edit', $gateway)->withInput($request->except('keys'))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('admin.payment_gateways.index')->with('success', __('online_payment.gateways.saved'));
    }
}
