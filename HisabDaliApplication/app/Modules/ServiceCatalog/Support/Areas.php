<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceClosedArea;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Builder;

/** M81.03 Where booking is open: the whole country, less what the admin has shut. Added by hand (batch 22). */
final class Areas
{
    /** Without an upazila the answer is about the district as a whole: one shut upazila does not shut it. */
    public static function isOpen(string $district, ?string $upazila = null, ServiceItem|ServiceCategory|null $of = null): bool
    {
        return self::closing($district, $upazila, $of) === null;
    }

    /** The row that shuts this place for this kind (null = for all of them), with its reason; or null while it is open. */
    public static function closing(string $district, ?string $upazila = null, ServiceItem|ServiceCategory|null $of = null): ?ServiceClosedArea
    {
        $category = $of instanceof ServiceItem ? $of->service_category_id : $of?->getKey();

        return ServiceClosedArea::query()->where('district', $district)
            ->where(fn (Builder $q) => $q->whereNull('upazila')->when($upazila !== null && $upazila !== '', fn (Builder $w) => $w->orWhereIn('upazila', Upazilas::spellings($district, $upazila))))
            ->where(fn (Builder $q) => $q->whereNull('service_category_id')->when($category !== null, fn (Builder $w) => $w->orWhere('service_category_id', $category)))
            ->orderByRaw('service_category_id is not null')->orderByRaw('upazila is not null')->first();
    }
}
