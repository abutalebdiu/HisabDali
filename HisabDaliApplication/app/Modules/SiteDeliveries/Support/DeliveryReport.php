<?php

namespace App\Modules\SiteDeliveries\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SiteDeliveries\Models\SiteDelivery;
use Symfony\Component\HttpFoundation\Response;

/** M64.03 Deliveries to sites with vehicle and hire, on paper and in Excel. Added by hand (batch 38). */
final class DeliveryReport
{
    public const KEY = 'commerce.hardware.site_deliveries';

    /** @param array<string, mixed> $f of DeliveryBook::figures() @param array<string, string> $filters */
    public static function respond(Business $b, User $user, ReportPeriod $p, array $f, array $filters, string $format): Response
    {
        $rows = $f['rows']->map(fn (SiteDelivery $d) => ['day' => Fmt::date($d->day->toDateString()), 'number' => (string) $d->challan->number, 'customer' => (string) $d->site->party?->name, 'site' => $d->site->name, 'goods' => DeliveryBook::goods($d), 'vehicle' => $d->vehicleLabel(), 'state' => (string) __('site_deliveries.states.'.$d->state),
            'hire' => Fmt::money(DeliveryBook::hireOf($d)), 'charge' => Fmt::money(DeliveryBook::chargeOf($d))])->all();
        $money = ['hire', 'charge'];

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('site_deliveries.columns.'.$k), 'money' => in_array($k, $money, true), 'align' => in_array($k, $money, true) ? 'right' : 'left'], ['day', 'number', 'customer', 'site', 'goods', 'vehicle', 'state', 'hire', 'charge']),
            $rows, ['day' => __('site_credits.total'), 'hire' => Fmt::money($f['hire']), 'charge' => Fmt::money($f['charge'])], $format, true, $filters);
    }
}
