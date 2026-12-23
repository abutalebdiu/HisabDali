<?php

namespace App\Modules\FreeInvoices\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M47.02 One step of a client's money with its voucher free_receipt: he
 * pays (into a wallet or an account), an advance is set against an invoice,
 * what was paid on an invoice becomes an advance, money goes back. Counts
 * while the voucher stands. Written only by Support\Receipts. Added by hand
 * (batch 29).
 */
class FreeReceipt extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PAYMENT = 'payment';

    public const USE = 'use';

    public const RELEASE = 'release';

    public const REFUND = 'refund';

    protected $attributes = ['fee_minor' => 0, 'transfer_minor' => 0, 'got_paisa' => 0, 'tax_paisa' => 0];

    protected $table = 'free_receipts';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'day' => 'date:Y-m-d', 'minor' => 'integer', 'fee_minor' => 'integer', 'transfer_minor' => 'integer', 'rate' => 'decimal:4', 'got_paisa' => 'integer', 'tax_paisa' => 'integer',
            'certificate_on' => 'date:Y-m-d', 'certificate_got_at' => 'datetime',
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

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(FreeReceiptRow::class, 'receipt_id')->withoutGlobalScope('business');
    }

    /** Only steps whose voucher was not taken back. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'free_receipts.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function isForeign(): bool
    {
        return $this->currency !== 'BDT';
    }

    /** What reached the wallet or the account, in the client's currency. */
    public function netMinor(): int
    {
        return $this->minor - $this->fee_minor - $this->transfer_minor;
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('free_receipts.kinds.'.$this->kind, [], $locale);
    }

    public function auditType(): string
    {
        return 'free_receipt';
    }

    public function auditLabel(): string
    {
        return trim($this->kindLabel('bn').' '.$this->voucher?->number);
    }
}
