<?php

namespace App\Modules\SiteDeliveries\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\SiteCredits\Support\Sites;
use App\Modules\SiteDeliveries\Models\SiteDelivery;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M64.03 Deliveries to read: the list of the day, goods in words, and what
 * vehicles cost and brought. Hire counts what stands in the books, so a paper
 * taken back anywhere is out of it. Added by hand (batch 38).
 */
final class DeliveryBook
{
    public const SHOWS = ['today', 'coming', 'all'];

    /** today: not there yet and due by today (late ones first), and what arrived today. @return Builder<SiteDelivery> */
    public static function list(Business $b, string $show, ?string $siteId = null): Builder
    {
        $today = Sites::today();
        $start = now('Asia/Dhaka')->startOfDay()->utc();
        $running = [SiteDelivery::PLANNED, SiteDelivery::ON_WAY];

        return Deliveries::query($b)->with(['challan.lines.unit', 'site.party', 'driver'])->when($siteId, fn ($q) => $q->where('customer_site_id', $siteId))
            ->when($show === 'today', fn ($q) => $q->where(fn ($w) => $w->where(fn ($r) => $r->whereIn('state', $running)->where('day', '<=', $today))->orWhere(fn ($r) => $r->where('state', SiteDelivery::ARRIVED)->where('arrived_at', '>=', $start)))->orderByRaw("case when state = 'arrived' then 1 else 0 end")->orderBy('day')->orderBy('created_at'))
            ->when($show === 'coming', fn ($q) => $q->whereIn('state', $running)->where('day', '>', $today)->orderBy('day')->orderBy('created_at'))
            ->when($show === 'all', fn ($q) => $q->orderByDesc('day')->orderByDesc('created_at'));
    }

    /** "২ টন রড ১২ মিমি, ১০০ বস্তা সিমেন্ট" as it stands on the challan. */
    public static function goods(SiteDelivery $d): string
    {
        return $d->challan->lines->map(fn ($l) => Display::quantity($l->qty).' '.$l->unitLabel(app()->getLocale()).' '.$l->description)->implode(', ');
    }

    /** Sales that still have goods to go to a site, the newest first: id => words. @return array<string, string> */
    public static function sales(Business $b, int $most = 100): array
    {
        $rows = Voucher::query()->withoutGlobalScope('business')->where('vouchers.business_id', $b->getKey())->where('voucher_type', 'sale')->where('vouchers.status', Voucher::POSTED)->join('site_sales as s', 's.voucher_id', '=', 'vouchers.id')->join('customer_sites as c', 'c.id', '=', 's.customer_site_id')->join('parties as p', 'p.id', '=', 'c.party_id')
            ->whereRaw("vouchers.meta->>'site_hire' is null")->whereRaw("exists (select 1 from voucher_lines l where l.voucher_id = vouchers.id and l.line_kind = 'item' and l.stock_location_id is not null and l.qty > coalesce((select sum(cl.qty) from challan_lines cl join challans ch on ch.id = cl.challan_id where cl.source_line_id = l.id and ch.status <> 'cancelled'), 0))")
            ->orderByDesc('vouchers.voucher_date')->orderByDesc('vouchers.created_at')->limit($most)->get(['vouchers.id', 'vouchers.number', 'vouchers.voucher_date', 'p.name as party', 'c.name as site']);

        return $rows->mapWithKeys(fn ($v) => [(string) $v->id => Display::date($v->voucher_date).' · '.$v->party.' · '.$v->site.' · '.$v->number])->all();
    }

    /**
     * Deliveries of some days with their hire out of the books.
     *
     * @return array{rows: Collection<int, SiteDelivery>, n: int, hire: int, charge: int, direct: int, sites: array<string, array{name: string, n: int, hire: int, charge: int}>, vehicles: array<string, array{name: string, n: int, hire: int, charge: int}>}
     */
    public static function figures(Business $b, string $from, string $to, ?string $siteId = null): array
    {
        $rows = Deliveries::query($b)->where('state', '!=', SiteDelivery::CANCELLED)->whereBetween('day', [$from, $to])->when($siteId, fn ($q) => $q->where('customer_site_id', $siteId))->with(['challan.lines.unit', 'site.party', 'hireVoucher', 'hireSale', 'driver'])->orderByDesc('day')->orderByDesc('created_at')->get();
        $out = ['rows' => $rows, 'n' => $rows->count(), 'hire' => 0, 'charge' => 0, 'direct' => 0, 'sites' => [], 'vehicles' => []];

        foreach ($rows as $d) {
            [$hire, $charge] = [self::hireOf($d), self::chargeOf($d)];
            $out['hire'] += $hire;
            $out['charge'] += $charge;
            $d->hire_by === 'customer' && $out['direct'] += $d->hire_paisa;

            foreach (['sites' => [(string) $d->customer_site_id, $d->site->party?->name.' · '.$d->site->name], 'vehicles' => [mb_strtolower($d->vehicle.'|'.$d->vehicle_number), $d->vehicleLabel() ?: (string) __('site_deliveries.no_vehicle')]] as $by => [$key, $name]) {
                $out[$by][$key] ??= ['name' => $name, 'n' => 0, 'hire' => 0, 'charge' => 0];
                $out[$by][$key]['n']++;
                $out[$by][$key]['hire'] += $hire;
                $out[$by][$key]['charge'] += $charge;
            }
        }

        foreach (['sites', 'vehicles'] as $by) {
            uasort($out[$by], fn (array $x, array $y) => [$y['n'], $y['hire']] <=> [$x['n'], $x['hire']]);
        }

        return $out;
    }

    /** What the vehicle cost the shop, as the books have it. */
    public static function hireOf(SiteDelivery $d): int
    {
        return $d->hireVoucher?->isPosted() ? (int) $d->hireVoucher->total_paisa : 0;
    }

    /** What the customer was charged for it. */
    public static function chargeOf(SiteDelivery $d): int
    {
        return $d->hireSale?->isPosted() ? (int) $d->hireSale->total_paisa : 0;
    }

    /** The weight or count of a line beside what was typed, in the words of the shop: "(2,000 কেজি)". */
    public static function beside(object $line, ?object $saleLine): string
    {
        if ($saleLine === null || $saleLine->item === null || (float) $saleLine->qty <= 0 || (string) $line->unit_id === (string) $saleLine->item->base_unit_id) {
            return '';
        }

        $base = Num::mulDiv(Num::parse((string) $saleLine->qty_base, Num::QTY), Num::parse((string) $line->qty, Num::QTY), Num::parse((string) $saleLine->qty, Num::QTY));

        return '('.Display::quantity(Num::format($base, 3)).' '.$saleLine->item->unitSymbol().')';
    }
}
