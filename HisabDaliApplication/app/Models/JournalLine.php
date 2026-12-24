<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * M13.01 / M13.11 One line of a ledger entry (SRS R1 Part 1 §5.3 G
 * "ledger_lines", insert-only). Exactly one of debit and credit is above
 * zero, in paisa. The four dimensions (party, asset, operation, branch)
 * are columns, never JSON (MOD M13 rule).
 */
class JournalLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;
    use \App\Modules\Home\Support\KeepsHomeWords; // batch 32: the words of a home are encrypted

    protected $table = 'ledger_lines';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'line_no' => 'integer',
            'debit' => 'integer',
            'credit' => 'integer',
            'is_closing' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A posted ledger line cannot be changed.'));
        static::deleting(fn () => throw new LogicException('A posted ledger line cannot be deleted.'));
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'entry_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }
}
