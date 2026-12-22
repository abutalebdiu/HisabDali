<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Billing\Models\BillingPlan;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Support\BillingException;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\Meters;
use App\Modules\Billing\Support\PlatformInvoices;
use App\Modules\Billing\Support\Plans;
use App\Modules\Billing\Support\Prices;
use App\Modules\Billing\Support\Subscriptions;
use App\Support\Access\Access;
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
 *
 * Batch 11: prices by the price rules with paid modules (M32.11), several
 * months at once, the discount of each own business (M32.13), and the page a
 * limited business sees in place of a form (M32.06).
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
        $next = [];
        $terms = [];

        if ($enabled && $row !== null && $row->status !== BusinessSubscription::CLOSED && $plan !== null) {
            $start = PlatformInvoices::nextStart($row, BillingSettings::today());

            if (! Prices::isFree($business, $plan, $start)) {
                $next = PlatformInvoices::feeLines($business, $plan, $start);

                // Batch 11 (M32.11): several months at once, with what is saved.
                foreach ((array) FeeSettings::get('terms') as $term) {
                    $lines = PlatformInvoices::feeLines($business, $plan, $start, (int) $term['months']);
                    $terms[] = $term + [
                        'amount_paisa' => array_sum(array_column($lines, 'amount_paisa')),
                        'saved_paisa' => array_sum(array_map(fn ($l) => collect($l['discounts'] ?? [])->where('kind', 'term')->sum('paisa'), $lines)),
                        'until' => $lines[0]['period_end'],
                    ];
                }
            }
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
            'terms' => $terms,
            // What each plan costs this business today: its type's price and its paid modules (M32.11).
            'prices' => $enabled ? Plans::forType($business->type)->map(fn (BillingPlan $p) => ['fee' => Prices::fee($p, $business->type), 'modules' => Prices::modules($business, $p)])->all() : [],
            'mine' => $enabled ? $this->ownBusinesses($business) : [],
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

    /**
     * M32.03: the next invoice now, to pay early or to work again after the
     * limit; batch 11: for several months at once, if the admin offers it.
     */
    public function invoice(Request $request): RedirectResponse
    {
        $months = array_map('intval', array_column((array) FeeSettings::get('terms'), 'months'));
        $data = $request->validate(['months' => ['nullable', 'integer', Rule::in([1, ...$months])]], [], ['months' => __('billing.months_word')]);

        try {
            $invoice = PlatformInvoices::forBusiness(CurrentBusiness::get(), 'owner', $request->user()?->getKey(), null, (int) ($data['months'] ?? 1));
        } catch (BillingException $e) {
            return redirect()->route('panel.subscription.show')->with($e->reason === 'free_plan' ? 'success' : 'error', $e->text());
        }

        return $invoice === null
            ? redirect()->route('panel.subscription.show')->with('success', __('platform_invoices.msg.nothing_to_pay'))
            : redirect()->route('panel.subscription.invoices.show', $invoice)->with('success', __('platform_invoices.msg.issued', ['number' => $invoice->number]));
    }

    /**
     * M32.06: what a limited business sees in place of a form it could not
     * save. The owner gets the way to pay, staff are told to ask the owner.
     */
    public function limited(): View|RedirectResponse
    {
        $business = CurrentBusiness::get();

        if (! Subscriptions::limited($business)) {
            return redirect()->route('panel.home');
        }

        $canPay = Access::allows('core.billing.subscription.view');

        return view('billing::subscription.limited', [
            'business' => $business,
            'canPay' => $canPay,
            'open' => $canPay ? PlatformInvoices::openFor($business) : null,
        ]);
    }

    /**
     * M32.13: the owner's businesses with the discount each gets, oldest
     * first; empty for an owner with only one.
     *
     * @return list<array{name: string, percent: int, free: bool, open: bool}>
     */
    private function ownBusinesses(Business $current): array
    {
        $all = Business::query()->where('owner_id', $current->owner_id)->where('status', '!=', 'closed')->orderBy('created_at')->orderBy('id')->get();

        return $all->count() < 2 ? [] : $all->map(function (Business $b) use ($current) {
            $plan = Plans::billed($b, Subscriptions::for($b));
            $free = $plan === null || Prices::isFree($b, $plan);

            return ['name' => (string) $b->name, 'percent' => $free ? 0 : FeeSettings::discountFor(PlatformInvoices::position($b)), 'free' => $free, 'open' => $b->is($current)];
        })->all();
    }
}
