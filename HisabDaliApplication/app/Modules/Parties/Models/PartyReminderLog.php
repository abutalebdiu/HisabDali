<?php

namespace App\Modules\Parties\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M10.05 One try to send a party an SMS from this module: a statement
 * after a voucher, a dues reminder (job or "send now") or the month-end
 * statement, and what came of it. Written only by PartySms.
 */
class PartyReminderLog extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['statement', 'dues_reminder', 'manual', 'monthly_statement'];

    public const SENT = 'sent';

    public const NO_BALANCE = 'no_balance';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    protected $table = 'party_reminder_logs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_paisa' => 'integer',
            'segments' => 'integer',
            'oldest_on' => 'date',
            'run_on' => 'date',
        ];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function wentOut(): bool
    {
        return $this->status === self::SENT;
    }
}
