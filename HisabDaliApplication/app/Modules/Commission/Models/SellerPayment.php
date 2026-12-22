<?php

namespace App\Modules\Commission\Models;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M18.09 A payment of commission to HisabDali: pending → approved | rejected,
 * never back. Made and decided only by SellerPayments. Added by hand
 * (batch 14), like InvoicePayment (M32.03).
 */
class SellerPayment extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::PENDING, self::APPROVED, self::REJECTED];

    protected $table = 'seller_payments';

    protected $guarded = ['*'];

    protected $hidden = ['sender_account'];

    protected $attributes = ['status' => self::PENDING, 'source' => 'seller'];

    protected function casts(): array
    {
        return [
            'sender_account' => 'encrypted', 'amount_paid_paisa' => 'integer', 'amount_received_paisa' => 'integer',
            'paid_on' => 'date:Y-m-d', 'decided_at' => 'datetime',
        ];
    }

    /** By transaction ID or the business's name. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(txn_id) like ?', [$like])
            ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', [$like])));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'expense_voucher_id')->withoutGlobalScope('business');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** "••••5678", or a dash for cash. */
    public function maskedAccount(): string
    {
        return $this->sender_last4 ? '••••'.$this->sender_last4 : '—';
    }

    public function methodLabel(): string
    {
        return (string) __('invoice_payments.options.method.'.$this->method);
    }

    public function auditType(): string
    {
        return 'seller_payment';
    }

    public function auditLabel(): string
    {
        return (string) $this->txn_id;
    }
}
