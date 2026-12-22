<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Requests\DiscountSettingsRequest;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\PlatformInvoices;
use App\Modules\Billing\Support\Plans;
use App\Modules\Billing\Support\Prices;
use App\Modules\Billing\Support\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * M32.13 Discount for an owner with more than one business, and M32.11 the
 * discount for several months at once (/admin/billing/discounts). Added by
 * hand: the steps the admin sets, and the owners it reaches now, with what
 * each of their businesses gets. A change counts from the next invoice.
 */
class DiscountSettingsController extends Controller
{
    public function edit(): View
    {
        $owners = User::query()
            ->whereIn('id', Business::query()->where('status', '!=', 'closed')->groupBy('owner_id')->havingRaw('count(*) > 1')->select('owner_id'))
            ->orderBy('name')->orderBy('id')
            ->paginate((int) BillingSettings::get('per_page'));

        $businesses = Business::query()->whereIn('owner_id', $owners->pluck('id'))->where('status', '!=', 'closed')
            ->orderBy('created_at')->orderBy('id')->get()->groupBy('owner_id');

        return view('billing::billing_discounts.edit', [
            'settings' => FeeSettings::all(),
            'owners' => $owners,
            'rows' => $businesses->map(fn ($list) => $list->map(fn (Business $b) => $this->row($b))->all())->all(),
            'enabled' => FeeSettings::enabled(),
        ]);
    }

    public function update(DiscountSettingsRequest $request): RedirectResponse
    {
        FeeSettings::save($request->valuesToSave(), (string) $request->input('change_reason'));

        return redirect()->route('admin.billing_discounts.edit')->with('success', __('billing_discounts.msg.saved'));
    }

    /** @return array{name: string, percent: int, why: string|null} why no discount counts, or null */
    private function row(Business $business): array
    {
        $row = Subscriptions::for($business);
        $plan = Plans::billed($business, $row);

        $why = match (true) {
            $plan === null || Prices::isFree($business, $plan) => 'free',
            $row?->status === BusinessSubscription::LIMITED => 'limited',
            default => null,
        };

        return ['name' => (string) $business->name, 'percent' => $why === 'free' ? 0 : FeeSettings::discountFor(PlatformInvoices::position($business)), 'why' => $why];
    }
}
