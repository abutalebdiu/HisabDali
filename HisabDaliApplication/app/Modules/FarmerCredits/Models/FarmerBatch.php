<?php

namespace App\Modules\FarmerCredits\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M60.02 One batch of a farmer (birds, fish, cattle) that goods were given for, and the day the money is expected. Written only by FarmerBatches. Added by hand (batch 36). */
class FarmerBatch extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'farmer_batches';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['started_on' => 'date:Y-m-d', 'sells_on' => 'date:Y-m-d', 'collect_on' => 'date:Y-m-d', 'sold_on' => 'date:Y-m-d', 'closed_on' => 'date:Y-m-d', 'day_set_at' => 'datetime', 'heads' => 'integer'];
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(FarmerFarm::class, 'farmer_farm_id')->withoutGlobalScope('business');
    }

    /** Which vouchers were for this batch. */
    public function sales(): HasMany
    {
        return $this->hasMany(FarmerBatchSale::class)->withoutGlobalScope('business');
    }

    /** Every change of the collection day, the first one first. */
    public function days(): HasMany
    {
        return $this->hasMany(FarmerBatchDay::class)->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function auditType(): string
    {
        return 'farmer_batch';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
