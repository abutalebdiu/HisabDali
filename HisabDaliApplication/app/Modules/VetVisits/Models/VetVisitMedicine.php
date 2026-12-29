<?php

namespace App\Modules\VetVisits\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M78.02 A medicine the vet advised, in the vet's own words. Nothing leaves the stock by it. Written by App\Modules\VetVisits\Support\Visits. Added by hand (batch 45). */
class VetVisitMedicine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'vet_visit_medicines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'sort' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }
}
