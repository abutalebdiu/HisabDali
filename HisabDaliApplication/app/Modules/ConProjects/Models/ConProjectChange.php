<?php

namespace App\Modules\ConProjects\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.01 Extra work, or work taken out of the contract (minus). One taken back stays, struck through. Added by hand (batch 28). */
class ConProjectChange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_project_changes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'cancelled_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }
}
