<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Ledger\Support\Money;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * M13.01 / M13.11 One balanced ledger entry (SRS R1 Part 1 §5.3 G
 * "ledger_entries"). Written only by App\Modules\Ledger\Support\Posting;
 * never changed or deleted once posted. A correction is a reversal entry
 * that points back with reverses_entry_id (FR-M13.11-13).
 *
 * Amounts are whole paisa: total 904800 = ৳9,048.00.
 */
class JournalEntry extends Model
{
    use BelongsToBusiness;
    use HasUuids;
    use \App\Modules\Home\Support\KeepsHomeWords; // batch 32: the words of a home are encrypted

    public const ORIGINAL = 'original';

    public const REVERSAL = 'reversal';

    public const ADJUSTMENT = 'adjustment';

    /** source_type of an entry typed on the manual journal page. */
    public const MANUAL = 'manual_journal';

    protected $table = 'ledger_entries';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'posted_at' => 'datetime',
            'posted_late' => 'boolean',
            'written_on' => 'date',
            'total' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Insert-only (FR-M13.11-02): the database refuses too on PostgreSQL.
        static::updating(fn () => throw new LogicException('A posted ledger entry cannot be changed. Post a reversal instead.'));
        static::deleting(fn () => throw new LogicException('A posted ledger entry cannot be deleted. Post a reversal instead.'));
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'entry_id')->withoutGlobalScope('business')->orderBy('line_no');
    }

    /** The entry this one reverses. */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_entry_id')->withoutGlobalScope('business');
    }

    /** The reversal of this entry, if it was reversed. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_entry_id')->withoutGlobalScope('business');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isOriginal(): bool
    {
        return $this->entry_kind === self::ORIGINAL;
    }

    public function isReversal(): bool
    {
        return $this->entry_kind === self::REVERSAL;
    }

    public function isReversed(): bool
    {
        return $this->isOriginal() && $this->reversal()->exists();
    }

    public function isManual(): bool
    {
        return $this->source_type === self::MANUAL;
    }

    /** "৳9,048.00" in the page's digits. */
    public function totalText(): string
    {
        // Batch 28 (M44.04): the total of a ticket sold below its cost is what it cost.
        return \App\Modules\AirTickets\Support\TicketVeil::hides($this->posting_rule) ? '—' : Money::show($this->total);
    }
}
