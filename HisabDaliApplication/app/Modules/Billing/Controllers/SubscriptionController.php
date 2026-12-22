<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Support\BillingException;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\Meters;
use App\Modules\Billing\Support\PlatformInvoices;
use App\Modules\Billing\Support\Plans;
use App\Modules\Billing\Support\Subscriptions;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * M32.10 The owner's page about this business's trial and fee
 * (/panel/subscription). Added by hand: status and dates, what each plan
 * costs, the discount for a 2nd and 3rd business, and what "limited"
 * means. While the fee system is off it only says that HisabDali is free
 * in the pilot.
 *
 * Batch 10 (M32.01 to M32.03): the owner chooses the plan, sees what each
 * one opens and includes, the add-ons in use, the next bill and the unpaid
 * invoice, and may ask for the next invoice early.
 */
class SubscriptionController extends Controller
{
    public function show(): View
    {
        $business = CurrentBusiness::get();
        $row = Subscriptions::for($business);
        $enabled = Subscriptions::enabled();
        $plan = $enabled ? Plans::billed($business, $row) : null;
        $position = PlatformInvoices::position($business);
        $next = null;

        if ($enabled && $row !== null && $row->status !== BusinessSubscription::CLOSED && $plan !== null && ! $plan->isFree()) {
            $next = PlatformInvoices::planLine($business, $plan, PlatformInvoices::nextStart($row, BillingSettings::today()));
        }

        return view('billing::subscription.show', [
            'business' => $business,
            'enabled' => $enabled,
            'row' => $row,
            'notice' => Subscriptions::notice($business),
            'plans' => Plans::forType($business->type)->values(),
            'plan' => $plan,
            'settings' => FeeSettings::all(),
            'position' => $position,
            'open' => $enabled ? PlatformInvoices::openFor($business) : null,
            'next' => $next,
            'meters' => $enabled ? Meters::preview($business, $plan) : [],
        ]);
    }

    /** M32.01: the plan from the next invoice on. */
    public function plan(Request $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validate(['plan' => ['required', 'string', Rule::in(Plans::forType($business->type)->keys()->all())]], [], ['plan' => __('billing.plan_word')]);

        try {
            $invoice = PlatformInvoices::choosePlan($business, $data['plan'], $request->user()?->getKey());
        } catch (BillingException $e) {
            return back()->with('error', $e->text());
        }

        $name = FeeSettings::planName($data['plan']);

        return $invoice === null
            ? redirect()->route('panel.subscription.show')->with('success', __('billing.msg.plan_chosen', ['plan' => $name]))
            : redirect()->route('panel.subscription.invoices.show', $invoice)->with('success', __('billing.msg.plan_new_invoice', ['plan' => $name, 'number' => $invoice->number]));
    }

    /** M32.03: the next invoice now, to pay early or to work again after the limit. */
    public function invoice(Request $request): RedirectResponse
    {
        try {
            $invoice = PlatformInvoices::forBusiness(CurrentBusiness::get(), 'owner', $request->user()?->getKey());
        } catch (BillingException $e) {
            return redirect()->route('panel.subscription.show')->with($e->reason === 'free_plan' ? 'success' : 'error', $e->text());
        }

        return $invoice === null
            ? redirect()->route('panel.subscription.show')->with('success', __('platform_invoices.msg.nothing_to_pay'))
            : redirect()->route('panel.subscription.invoices.show', $invoice)->with('success', __('platform_invoices.msg.issued', ['number' => $invoice->number]));
    }
}
