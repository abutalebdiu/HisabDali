<?php

namespace App\Modules\QrMessages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M35.04 The business told HisabDali about a message, and what came of it. Written only by QrMessageReports. Added by hand (batch 23). */
class QrMessageReport extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public const REASONS = ['threat', 'abuse', 'cheat', 'spam', 'other'];

    /** nothing: no rule was broken; stopped: this sender writes to nobody any more. */
    public const RESULTS = ['nothing', 'stopped'];

    protected $table = 'qr_message_reports';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(QrMessage::class, 'qr_message_id')->withoutGlobalScope('business');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }
}
