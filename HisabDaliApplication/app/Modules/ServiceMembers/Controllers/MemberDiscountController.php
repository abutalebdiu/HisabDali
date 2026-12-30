<?php

namespace App\Modules\ServiceMembers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceMembers\Requests\MemberDiscountRequest;
use App\Modules\ServiceMembers\Support\MemberDiscounts;
use App\Modules\ServiceMembers\Support\MemberException;
use Illuminate\Http\RedirectResponse;

/** M81.16 A provider types, changes or takes away the discount for members; the form stands on /panel/service_prices. Added by hand (batch 48). */
class MemberDiscountController extends Controller
{
    public function update(MemberDiscountRequest $request): RedirectResponse
    {
        $to = redirect()->to(route('panel.service_prices.index').'#members');

        try {
            MemberDiscounts::set($request->provider(), $request->bp());
        } catch (MemberException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('service_members.done.'.($request->bp() === null ? 'percent_none' : 'percent')));
    }
}
