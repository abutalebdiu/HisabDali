<?php

namespace App\Modules\Sms\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * M22.07 The SMS balance of one business, in segments (table sms_wallets,
 * one row per business). Written by hand. Changed only by
 * App\Modules\Sms\Support\SmsWallet and BusinessSms, never by a form;
 * the balance can never go below 0 (BR-M22.07-01).
 *
 * alert_level is the last low-balance alert: null (none), low or empty
 * (BR-M22.07-03).
 */
class SmsWalletAccount extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const LOW = 'low';

    public const EMPTY = 'empty';

    protected $table = 'sms_wallets';

    protected $fillable = [];

    protected $attributes = ['balance' => 0];

    protected function casts(): array
    {
        return [
            'balance' => 'integer',
            'alerted_at' => 'datetime',
        ];
    }
}
