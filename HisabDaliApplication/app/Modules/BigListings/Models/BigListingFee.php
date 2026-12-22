<?php

namespace App\Modules\BigListings\Models;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M15.14 One payment of the listing fee: pending → approved | rejected, never
 * back. Made and decided only by BigFees. Added by hand (batch 17), like
 * SellerPayment (M18.09).
 */
class BigListingFee extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STATES = [self::PENDING, self::APPROVED, self::REJECTED];

    protected $table = 'big_listing_fees';

    protected $guarded = ['*'];

    protected $hidden = ['sender_account'];

    protected $attributes = ['state' => self::PENDING];

    protected function casts(): array
    {
        return ['sender_account' => 'encrypted', 'fee_paisa' => 'integer', 'received_paisa' => 'integer', 'days' => 'integer', 'paid_on' => 'date:Y-m-d', 'decided_at' => 'datetime'];
    }

    /** By transaction ID, the business's name or the listing's. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(txn_id) like ?', [$like])
            ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', [$like]))
            ->orWhereHas('big.listing', fn (Builder $l) => $l->whereRaw('lower(name) like ?', [$like])));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function big(): BelongsTo
    {
        return $this->belongsTo(BigListing::class, 'big_listing_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->state === self::PENDING;
    }

    public function methodLabel(): string
    {
        return (string) __('invoice_payments.options.method.'.$this->method);
    }

    /** "••••5678", or a dash. */
    public function maskedAccount(): string
    {
        return $this->sender_last4 ? '••••'.$this->sender_last4 : '—';
    }

    public function auditType(): string
    {
        return 'big_listing_fee';
    }

    public function auditLabel(): string
    {
        return (string) $this->txn_id;
    }
}
