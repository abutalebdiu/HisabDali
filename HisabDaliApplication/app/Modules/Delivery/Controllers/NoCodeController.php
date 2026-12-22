<?php

namespace App\Modules\Delivery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Delivery\Models\DeliveryCode;
use App\Modules\Delivery\Support\DeliverySettings;
use App\Support\BanglaInput;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M19.02 Orders finished without the buyer's code, for HisabDali's admins;
 * only to look at. Shops that do it often stand on top. The buyer's mobile
 * is masked and the address never shown. Added by hand (batch 14).
 */
class NoCodeController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $days = (int) DeliverySettings::get('no_code_days');
        $rows = DeliveryCode::query()->withoutGlobalScope('business')->where('proved_at', '>=', now()->subDays($days));
        $without = (clone $rows)->whereIn('proof', [DeliveryCode::WHY, DeliveryCode::NONE]);

        return view('delivery::admin.no_code', [
            'codes' => (clone $without)
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->whereHas('order', fn ($o) => $o->whereRaw('lower(number) like ?', ['%'.addcslashes(mb_strtolower((string) BanglaInput::digits($search)), '%_\\').'%']))
                    ->orWhereHas('shop', fn ($b) => $b->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%']))))
                ->with(['order', 'shop', 'prover'])->orderByDesc('proved_at')->orderBy('id')
                ->paginate((int) DeliverySettings::get('per_page'))->withQueryString(),
            'top' => (clone $without)->toBase()->join('businesses', 'businesses.id', '=', 'delivery_codes.business_id')
                ->selectRaw('businesses.name, count(*) as n')->groupBy('businesses.id', 'businesses.name')->orderByDesc('n')->orderBy('businesses.name')->limit(5)->get(),
            'with' => (clone $rows)->where('proof', DeliveryCode::CODE)->count(),
            'without' => (clone $without)->count(),
            'days' => $days,
            'search' => $search,
        ]);
    }
}
