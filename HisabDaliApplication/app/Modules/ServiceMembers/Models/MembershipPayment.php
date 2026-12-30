<?php

namespace App\Modules\ServiceMembers\Models;

use App\Models\User;
use App\Modules\PlatformPay\Support\PaidOnline;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M81.16 How a membership was paid: by hand (an admin compares the
 * transaction ID) or through a payment company (M32.05). pending → approved |
 * rejected, never back. The sender's account is encrypted, its last four
 * digits stand beside it. Written only by MemberOrders. Added by hand (batch 48).
 */
class MembershipPayment extends Model
{
    use HasUuids;
    use PaidOnline;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $table = 'service_membership_payments';

    protected $guarded = ['*'];

    protected $hidden = ['sender_account'];

    protected $attributes = ['status' => self::PENDING];

    protected function casts(): array
    {
        return ['sender_account' => 'encrypted', 'received_paisa' => 'integer', 'paid_on' => 'date:Y-m-d', 'decided_at' => 'datetime'];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(ServiceMembership::class, 'membership_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** "••••5678", or a dash when it was paid online. */
    public function maskedAccount(): string
    {
        return $this->sender_last4 ? '••••'.$this->sender_last4 : '—';
    }

    public function auditLabel(): string
    {
        return (string) $this->txn_id;
    }
}
