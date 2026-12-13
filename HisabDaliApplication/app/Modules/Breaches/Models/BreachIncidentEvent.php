<?php

namespace App\Modules\Breaches\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * M26.08 One row of an incident's history (breach_incident_events). Added by
 * hand. Append-only (FR-M26.08-03): the model refuses to update or delete,
 * and on PostgreSQL a trigger refuses too. kind: opened, updated, triaged,
 * note, hold_placed, subjects_added, action, contained, decision, notice_saved,
 * notice_approved, notice_wave, notice_paused, notice_resumed, report_generated,
 * reported, reminder, closed, reopened, hold_released.
 */
class BreachIncidentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'breach_incident_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('breach_incident_events is append-only'));
        static::deleting(fn () => throw new LogicException('breach_incident_events is append-only'));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
