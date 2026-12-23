<?php

namespace App\Modules\FreeProjects\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M47.01 A part of the work with a price of its own, in the currency of the
 * project; for a project with a sum each month, one month. Written only by
 * Support\Milestones. Added by hand (batch 29).
 */
class FreeMilestone extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'free_milestones';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'month' => 'date:Y-m-d', 'done_on' => 'date:Y-m-d', 'price_minor' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(FreeProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function scopeUnbilled(Builder $query): Builder
    {
        return $query->whereNull('free_milestones.invoice_id');
    }

    public function isBilled(): bool
    {
        return $this->invoice_id !== null;
    }

    public function isLate(?string $today = null): bool
    {
        return $this->done_on === null && $this->due_on !== null && $this->due_on->toDateString() < ($today ?? now('Asia/Dhaka')->toDateString());
    }
}
