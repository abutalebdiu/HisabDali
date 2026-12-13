<?php

namespace App\Modules\Lots\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotSettings;
use App\Modules\Lots\Support\LotView;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

/**
 * M09.03 Dashboard card "মেয়াদ শেষের পথে" (FR-M09.03-13): open lots with
 * stock whose expiry date has passed or falls within the business's
 * "days before expiry" (expiry_alert_days), soonest first. At most
 * lots.card_max rows and "আরও n টি". Hidden when nothing is near expiry
 * (empty: hide) or when the warning is off (0 days). Quantities only, so
 * the money switch changes nothing. Added by hand (batch 7).
 */
final class ExpiringLotsCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $days = LotSettings::expiryAlertDays($b);

        if ($days <= 0) {
            return ['rows' => [], 'empty' => true, 'more' => null, 'more_url' => null];
        }

        $today = LotView::today();
        $until = CarbonImmutable::parse($today)->addDays($days)->toDateString();

        $query = Lot::withoutGlobalScope('business')->where('business_id', $b->getKey())
            ->where('status', Lot::OPEN)->where('qty_balance', '>', 0)
            ->whereNotNull('expires_on')->where('expires_on', '<=', $until);

        $total = (clone $query)->count();
        $max = (int) LotSettings::get('card_max');
        $lots = $query->with(['item.baseUnit', 'item.packUnit'])->orderBy('expires_on')->orderBy('lot_no')->limit($max)->get();

        $canOpen = ReportAccess::holds($b, $u, 'core.inventory.lot.view') && Route::has('panel.lots.show');

        $rows = $lots->map(function (Lot $lot) use ($b, $today, $canOpen) {
            $left = $lot->daysLeft($today);

            return [
                'title' => __('lots.card.row', [
                    'lot' => $lot->lot_no,
                    'item' => $lot->item?->name,
                    'qty' => $lot->item ? StockQty::text($lot->item, $lot->qty_balance, $b) : Display::quantity($lot->qty_balance),
                ]),
                'sub' => $left !== null && $left < 0
                    ? __('lots.chips.expired')
                    : __('lots.chips.expiring', ['days' => Display::number((int) $left)]),
                'url' => $canOpen ? route('panel.lots.show', $lot) : null,
                'tone' => $left !== null && $left < 0 ? 'bad' : null,
            ];
        })->all();

        $moreUrl = ReportAccess::holds($b, $u, 'core.inventory.lot.view') && Route::has('panel.lots.alerts') ? route('panel.lots.alerts') : null;

        return [
            'rows' => $rows,
            'empty' => $total === 0,
            'more' => $total > count($rows) ? __('lots.card.more', ['n' => Display::number($total - count($rows))]) : null,
            'more_url' => $moreUrl,
        ];
    }
}
