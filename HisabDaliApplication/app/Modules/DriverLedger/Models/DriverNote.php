<?php

namespace App\Modules\DriverLedger\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Drivers\Models\Driver;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M38.06 "The account does not match": a day and a few words of a driver, and the answer. Written only by DriverNotes. Added by hand (batch 24). */
class DriverNote extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const ANSWERED = 'answered';

    public const CLOSED = 'closed';

    protected $table = 'driver_notes';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'answered_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function view(): BelongsTo
    {
        return $this->belongsTo(DriverView::class, 'driver_view_id')->withoutGlobalScope('business');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScope('business');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function isClosed(): bool
    {
        return $this->state === self::CLOSED;
    }

    public function auditType(): string
    {
        return 'driver_note';
    }

    public function auditLabel(): string
    {
        return (string) $this->driver?->displayName();
    }
}
