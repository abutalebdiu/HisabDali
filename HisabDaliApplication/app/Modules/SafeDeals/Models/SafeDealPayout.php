<?php

namespace App\Modules\SafeDeals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.18 Money of a finished deal that the payment company sends to the seller: due, agreed to by one admin, written down as sent by another. Written only by Support\SafeDealMoney. Added by hand (batch 48). */
class SafeDealPayout extends Model
{
    use HasUuids;

    public const DUE = 'due';

    public const APPROVED = 'approved';

    public const SENT = 'sent';

    protected $table = 'safe_deal_payouts';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DUE];

    protected function casts(): array
    {
        return ['net_paisa' => 'integer', 'approved_at' => 'datetime', 'sent_at' => 'datetime', 'sent_on' => 'date:Y-m-d'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(SafeDeal::class, 'safe_deal_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SafeDealAccount::class, 'safe_deal_account_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function auditLabel(): string
    {
        return (string) $this->deal?->number;
    }
}
