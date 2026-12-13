<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\Subscriptions;
use App\Support\Access\CurrentBusiness;
use Illuminate\View\View;

/**
 * M32.10 The owner's page about this business's trial and fee
 * (/panel/subscription). Added by hand: status and dates, what each plan
 * costs, the discount for a 2nd and 3rd business, and what "limited"
 * means. While the fee system is off it only says that HisabDali is free
 * in the pilot. Nothing is paid from here in R1 (M32.05 is R2).
 */
class SubscriptionController extends Controller
{
    public function show(): View
    {
        $business = CurrentBusiness::get();

        // Which paying business of this owner this is (1 = first), for the discount (M32.13).
        $position = Business::query()
            ->where('owner_id', $business->owner_id)
            ->where('status', '!=', 'closed')
            ->where('created_at', '<=', $business->created_at)
            ->count();

        return view('billing::subscription.show', [
            'business' => $business,
            'enabled' => Subscriptions::enabled(),
            'row' => Subscriptions::for($business),
            'notice' => Subscriptions::notice($business),
            'plans' => FeeSettings::plans(),
            'settings' => FeeSettings::all(),
            'position' => max(1, $position),
        ]);
    }
}
