<?php

namespace App\Modules\SalonSupplies\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\SalonServices\Models\SalonService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.05 What a service uses up on average. Written only by Support\Recipes. Added by hand (batch 26). */
class ServiceSupply extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_service_supplies';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(SalonService::class, 'service_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
