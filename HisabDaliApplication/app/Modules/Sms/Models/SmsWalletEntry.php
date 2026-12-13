<?php

namespace App\Modules\Sms\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M22.06 / M22.07 One change of a business's SMS balance (table
 * sms_wallet_entries; the SRS's sms_balance_ledger). Written by hand. Rows
 * are only added, never changed or deleted, each with the balance after it.
 *
 * Reasons: purchase (M32.08), grant (M24.12), send (BusinessSms), refund
 * (a failed send, BR-M22.06-02), adjust, expire (not used yet).
 */
class SmsWalletEntry extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PURCHASE = 'purchase';

    public const GRANT = 'grant';

    public const SEND = 'send';

    public const REFUND = 'refund';

    public const ADJUST = 'adjust';

    public const EXPIRE = 'expire';

    public const REASONS = [self::PURCHASE, self::GRANT, self::SEND, self::REFUND, self::ADJUST, self::EXPIRE];

    /** Reasons SmsWallet::credit() takes. */
    public const CREDIT_REASONS = [self::PURCHASE, self::GRANT, self::REFUND, self::ADJUST];

    protected $table = 'sms_wallet_entries';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'change' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The SMS this entry paid for or gave back, when there is one. */
    public function smsMessage(): ?SmsMessage
    {
        if ($this->ref_type !== (new SmsMessage)->getMorphClass() || $this->ref_id === null) {
            return null;
        }

        return SmsMessage::withoutGlobalScope('business')->where('business_id', $this->business_id)->find($this->ref_id);
    }
}
