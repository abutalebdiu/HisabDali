<?php

namespace App\Modules\Lots\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Models\StockAlert;
use App\Modules\Lots\Support\LotSettings;
use App\Modules\Lots\Support\LotView;
use App\Modules\Lots\Support\LowStock;
use App\Modules\Lots\Support\StockAlerts;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * M09.03 / M09.04 Stock alerts page: lots past or near their expiry
 * (FR-M09.03-12, -13), items at or below their low-stock level
 * (FR-M09.04-01..05, expired lot stock left out) and the notices the daily
 * check raised; the "days before expiry" setting. Stands in for in-app
 * notifications until the Notifications module is in (StockAlerts::send
 * hands them over when it is). Added by hand (batch 7).
 */
class LotAlertController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = LotView::today();
        $days = LotSettings::expiryAlertDays($business);
        $until = CarbonImmutable::parse($today)->addDays($days)->toDateString();

        $base = Lot::query()->where('status', Lot::OPEN)->where('qty_balance', '>', 0)->whereNotNull('expires_on')
            ->with(['item.baseUnit', 'item.packUnit'])->orderBy('expires_on')->orderBy('lot_no');

        $expired = (clone $base)->where('expires_on', '<', $today)->limit(200)->get();
        $expiring = $days > 0 ? (clone $base)->whereBetween('expires_on', [$today, $until])->limit(200)->get() : collect();

        $recent = StockAlert::query()->with(['item', 'lot'])->orderByDesc('created_at')
            ->limit((int) LotSettings::get('alerts_shown'))->get();

        return view('lots::lot_alerts.index', [
            'business' => $business,
            'today' => $today,
            'days' => $days,
            'expired' => $expired,
            'expiring' => $expiring,
            'low' => LowStock::lowItems($business, $today),
            'lowOn' => LotSettings::lowStockAlert($business),
            'recent' => $recent,
            'texts' => $recent->mapWithKeys(fn (StockAlert $a) => [$a->id => StockAlerts::text($business, $a, app()->getLocale())])->all(),
        ]);
    }

    /** Business setting expiry_alert_days (0 = no warning, up to 180). */
    public function updateSettings(Request $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $max = (int) LotSettings::get('expiry_alert_days_max');
        $request->merge(['expiry_alert_days' => \App\Support\BanglaInput::number($request->input('expiry_alert_days'))]);
        $data = Validator::make($request->all(), [
            'expiry_alert_days' => ['required', 'integer', 'min:0', "max:{$max}"],
        ], [], ['expiry_alert_days' => __('lots.alerts.days_label')])->validate();

        $old = LotSettings::expiryAlertDays($business);
        $new = (int) $data['expiry_alert_days'];

        if ($old !== $new) {
            $business->forceFill(['settings' => [...(array) ($business->settings ?? []), 'expiry_alert_days' => $new]])->save();

            Audit::record('core.business.settings.updated', $business,
                summary: __('lots.alerts.days_saved', ['days' => $new], 'bn'),
                changes: ['expiry_alert_days' => [$old, $new]],
                business: (string) $business->getKey());
        }

        return redirect()->route('panel.lots.alerts')->with('success', __('lots.alerts.days_saved', ['days' => \App\Support\Display::number($new)]));
    }

    /** Run today's check for this business now (the daily job does the same at 07:00). */
    public function check(): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $counts = StockAlerts::runFor($business);

        return redirect()->route('panel.lots.alerts')->with('success', __('lots.alerts.checked', [
            'n' => \App\Support\Display::number(array_sum(array_map('intval', $counts))),
        ]));
    }
}
