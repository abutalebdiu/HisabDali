<?php

namespace App\Modules\ServiceCatalog\Models;

use App\Models\User;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.03 A district or upazila where booking is shut, for all services or one kind. Everywhere else it is open. Added by hand (batch 22). */
class ServiceClosedArea extends Model
{
    use HasUuids;

    protected $table = 'service_closed_areas';

    protected $fillable = ['district', 'upazila', 'service_category_id', 'reason'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /** The admin who shut it. */
    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "সাভার, ঢাকা", or "ঢাকা (পুরো জেলা)". */
    public function placeLabel(?string $locale = null): string
    {
        $en = ($locale ?? app()->getLocale()) === 'en';
        $names = Locations::district($this->district);
        $district = $names === null ? (string) $this->district : $names[$en ? 'en' : 'bn'];

        return $this->upazila === null
            ? (string) __('service_catalog.areas.whole', ['district' => $district], $locale)
            : ($en ? Upazilas::label($this->district, $this->upazila) : $this->upazila).', '.$district;
    }

    public function auditLabel(): string
    {
        return $this->placeLabel('bn');
    }
}
