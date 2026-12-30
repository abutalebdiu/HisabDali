<?php

namespace App\Modules\Breaches\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M26.08 An affected user, business or party of an incident
 * (breach_incident_subjects). Added by hand. Holds IDs only, never names or
 * numbers (BR-M26.08-05). notice_status: pending → sent, failed,
 * not_contactable or not_required (§6); sms_status and guardian_sms (the SMS
 * to a minor's guardian): null, waiting (over the SMS day cap, FR-M26.08-11,
 * or the server cannot send), sent, failed or same (told already).
 */
class BreachIncidentSubject extends Model
{
    public const TYPES = ['user', 'business', 'party'];

    public const NOTICE_STATUSES = ['pending', 'sent', 'failed', 'not_contactable', 'not_required'];

    protected $table = 'breach_incident_subjects';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data_categories' => 'array',
            'legal_hold' => 'boolean',
            'held_at' => 'datetime',
            'released_at' => 'datetime',
            'notified_at' => 'datetime',
            'notice_attempts' => 'integer',
            'sms_sent_at' => 'datetime',
            'sms_try_after' => 'datetime',
            'sms_attempts' => 'integer',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(BreachIncident::class, 'incident_id');
    }

    public function isDone(): bool
    {
        return $this->notice_status !== 'pending';
    }
}
