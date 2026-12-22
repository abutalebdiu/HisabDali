<?php

namespace App\Modules\Couriers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\Couriers\Support\Parcels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * M19.04 A courier's server calls here when something moved. The address
 * holds the seller's own long key; what it says is only a reason to look:
 * we ask the courier ourselves. The answer tells nothing about whether the
 * parcel is known. Added by hand (batch 17).
 */
class CourierNoticeController extends Controller
{
    public function __invoke(Request $request, string $key): JsonResponse
    {
        $account = SellerCourier::query()->withoutGlobalScope('business')->where('notice_key', $key)->where('enabled', true)->with('courier')->first();
        abort_if($account === null, 404);
        Parcels::notice($account, $request->all());

        return response()->json(['status' => 'success']);
    }
}
