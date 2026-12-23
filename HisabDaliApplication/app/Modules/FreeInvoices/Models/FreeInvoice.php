<?php

namespace App\Modules\FreeInvoices\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M47.02 One invoice: draft, issued (in the books) or cancelled. Sums are in
 * its currency, in whole cents; what is paid is asked of Support\Invoices.
 * Written only by Support\Invoices. Added by hand (batch 29).
 */
class FreeInvoice extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DRAFT = 'draft';

    public const ISSUED = 'issued';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::DRAFT, self::ISSUED, self::CANCELLED];

    protected $attributes = ['state' => self::DRAFT, 'discount_minor' => 0, 'language' => 'en', 'show_taka' => false];

    protected $table = 'free_invoices';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4', 'subtotal_minor' => 'integer', 'discount_minor' => 'integer', 'total_minor' => 'integer', 'total_paisa' => 'integer', 'show_taka' => 'boolean',
            'issued_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'sent_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(FreeProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(FreeInvoiceLine::class, 'invoice_id')->withoutGlobalScope('business')->orderBy('no');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(FreeReceiptRow::class, 'invoice_id')->withoutGlobalScope('business');
    }

    public function isDraft(): bool
    {
        return $this->state === self::DRAFT;
    }

    /** In the books. */
    public function isIssued(): bool
    {
        return $this->state === self::ISSUED;
    }

    public function isForeign(): bool
    {
        return $this->currency !== 'BDT';
    }

    /** FV-…, or null while it is a draft. */
    public function number(): ?string
    {
        return $this->voucher_id === null ? null : $this->voucher?->number;
    }

    /** "FV-0004" or "খসড়া, Bright Pixel LLC". */
    public function label(?string $locale = null): string
    {
        return $this->number() ?? (string) __('free_invoices.draft_of', ['client' => $this->party?->name], $locale);
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('free_invoices.states.'.$this->state, [], $locale);
    }

    public function auditType(): string
    {
        return 'free_invoice';
    }

    public function auditLabel(): string
    {
        return $this->label('bn');
    }
}
