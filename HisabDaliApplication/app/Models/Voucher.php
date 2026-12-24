<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\StockMovement;
use App\Support\Sync\HasClientId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M13.12 One money document (sale, purchase, expense, transfer, owner
 * money ...) with its lines (SRS R1 Part 1 "vouchers", Part 4b M13.12).
 *
 * Made and reversed only by App\Modules\Vouchers\Support\Vouchers, which
 * also posts the ledger entry and moves the stock. Money in paisa:
 * total_paisa 200000 = ৳2,000.00; due_paisa = total − paid (generated).
 *
 * Business scope like Party: every query sees only the open business;
 * services that work across businesses (inter-business pairs, seeders)
 * call withoutGlobalScope('business').
 */
class Voucher extends Model
{
    use BelongsToBusiness;
    use HasClientId;
    use HasUuids;
    use \App\Modules\Home\Support\KeepsHomeWords; // batch 32: the words of a home are encrypted

    public const POSTED = 'posted';

    public const REVERSED = 'reversed';

    // Added by hand (batch 9, M14.01): "pos" for a POS counter bill (migration 2026_12_17_290700 in app/Modules/Pos).
    public const ORIGINS = ['app', 'web', 'ai', 'system', 'pos'];

    protected $table = 'vouchers';

    /** Everything is set by the voucher service; nothing comes from a form directly. */
    protected $guarded = ['id'];

    protected $attributes = [
        'status' => self::POSTED,
        'origin' => 'web',
        'subtotal_paisa' => 0,
        'discount_paisa' => 0,
        'paid_paisa' => 0,
        'flags' => '[]',
        'meta' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'voucher_date' => 'date',
            'subtotal_paisa' => 'integer',
            'discount_paisa' => 'integer',
            'total_paisa' => 'integer',
            'paid_paisa' => 'integer',
            'due_paisa' => 'integer',
            'reversed_at' => 'datetime',
            'flags' => 'array',
            'meta' => 'array',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(VoucherLine::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    /** The voucher this one points to: the sale of a return, the bill of a payment, the voucher a correction replaced. */
    public function ref(): BelongsTo
    {
        return $this->belongsTo(self::class, 'ref_voucher_id')->withoutGlobalScope('business');
    }

    /** Vouchers that point to this one (returns, payments, corrections). */
    public function referencedBy(): HasMany
    {
        return $this->hasMany(self::class, 'ref_voucher_id')->withoutGlobalScope('business');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id')->withoutGlobalScope('business');
    }

    public function counterpartBusiness(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'counterpart_business_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * Stock movements this voucher made (and their reversals). Right after
     * Vouchers::create moved stock, the relation is already set to the rows
     * StockService::move returned, so a type's ledgerLines() can read the
     * costs without another query.
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'source_id')
            ->withoutGlobalScope('business')
            ->where('source_type', $this->getMorphClass())
            ->orderBy('created_at');
    }

    /** The other voucher of an inter-business pair (in the other business). */
    public function pairVoucher(): ?self
    {
        if ($this->pair_id === null) {
            return null;
        }

        return self::withoutGlobalScope('business')->where('pair_id', $this->pair_id)->whereKeyNot($this->getKey())->first();
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), self::POSTED);
    }

    public function scopeReversed(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), self::REVERSED);
    }

    public function scopeOfType(Builder $query, string|array $types): Builder
    {
        return $query->whereIn($this->qualifyColumn('voucher_type'), (array) $types);
    }

    /** Search by number (Bangla digits too), party name or note (FR-M13.12-19). */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if (mb_strlen($term) < 2) {
            return $query;
        }

        $ascii = strtr($term, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $like = '%'.mb_strtolower($ascii).'%';

        // Batch 32: notes of a home are encrypted; they are looked through here.
        $hidden = \App\Modules\Home\Support\HomeWords::found(\App\Support\Access\CurrentBusiness::id(), $term);

        return $query->where(function (Builder $q) use ($like, $term, $hidden) {
            $q->whereRaw('LOWER(vouchers.number) LIKE ?', [$like])
                ->when($hidden === null, fn (Builder $n) => $n->orWhereRaw('LOWER(vouchers.notes) LIKE ?', ['%'.mb_strtolower($term).'%']), fn (Builder $n) => $n->orWhereIn('vouchers.id', $hidden))
                ->orWhereHas('party', fn (Builder $p) => $p->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($term).'%']));
        });
    }

    public function isPosted(): bool
    {
        return $this->status === self::POSTED;
    }

    public function isReversed(): bool
    {
        return $this->status === self::REVERSED;
    }

    /** Charges on top of the money moved, computed when read (FR-M13.12-10). */
    public function chargesPaisa(): int
    {
        return (int) $this->lines->where('line_kind', VoucherLine::CHARGE)->sum('amount_paisa');
    }

    /** due_paisa from the column, or worked out when the row was just made in memory. */
    public function duePaisa(): int
    {
        return (int) ($this->getAttribute('due_paisa') ?? ($this->total_paisa - $this->paid_paisa));
    }

    public function hasFlag(string $flag): bool
    {
        return in_array($flag, (array) $this->flags, true);
    }

    /** One meta value. */
    public function metaValue(string $key, mixed $default = null): mixed
    {
        return data_get($this->meta ?? [], $key, $default);
    }

    public function auditType(): string
    {
        return 'voucher';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
