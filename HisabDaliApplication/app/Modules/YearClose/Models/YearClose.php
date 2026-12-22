<?php

namespace App\Modules\YearClose\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M13.20 One closing of one fiscal year. Written only by
 * App\Modules\YearClose\Support\YearCloses. Added by hand (batch 21).
 */
class YearClose extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const CLOSED = 'closed';

    public const REOPENED = 'reopened';

    /** source_type of the closing entry in the ledger. */
    public const SOURCE = 'year_close';

    protected $table = 'year_closes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'lock_before' => 'date:Y-m-d',
            'income_paisa' => 'integer', 'expense_paisa' => 'integer', 'profit_paisa' => 'integer',
            'checks' => 'array', 'closed_at' => 'datetime', 'reopened_at' => 'datetime', 'late_told_at' => 'datetime',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'entry_id')->withoutGlobalScope('business');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function isClosed(): bool
    {
        return $this->state === self::CLOSED;
    }

    public function auditType(): string
    {
        return 'year_close';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
