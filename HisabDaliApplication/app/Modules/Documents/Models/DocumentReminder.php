<?php

namespace App\Modules\Documents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Document;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M34.02 One expiry reminder that went out for a paper: the step (days
 * before the last day, 0 = ended) and on which ways. Written only by
 * App\Modules\Documents\Support\ExpiryReminders. Added by hand (batch 11).
 */
class DocumentReminder extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'document_reminders';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'expires_on' => 'date:Y-m-d',
            'run_on' => 'date:Y-m-d',
            'step' => 'integer',
            'days_left' => 'integer',
            'told' => 'integer',
            'emails' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withoutGlobalScope('business');
    }
}
