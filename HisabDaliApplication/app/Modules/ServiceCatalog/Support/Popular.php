<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use Illuminate\Support\Collection;

/** M81.01 What stands in front on /services: what was booked most lately; until there are bookings, one of each kind, said as that. Added by hand (batch 22). */
final class Popular
{
    public const DAYS = 90;

    /**
     * @param  Collection<int, ServiceItem>  $items  all open services, in order
     * @return array{booked: bool, items: Collection<int, ServiceItem>}
     */
    public static function of(Collection $items, int $most = 6): array
    {
        $counts = ServiceBooking::query()->whereNull('parent_id')->where('created_at', '>=', now()->subDays(self::DAYS))->toBase()->selectRaw('service_item_id, count(*) as n')->groupBy('service_item_id')->pluck('n', 'service_item_id');
        $booked = $items->filter(fn (ServiceItem $i) => $counts->has((string) $i->getKey()))->sortByDesc(fn (ServiceItem $i) => (int) $counts[(string) $i->getKey()])->take($most)->values();

        if ($booked->count() === $most) {
            return ['booked' => true, 'items' => $booked];
        }

        return ['booked' => false, 'items' => $items->unique('service_category_id')->take($most)->values()];
    }
}
