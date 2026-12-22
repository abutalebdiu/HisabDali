<?php

namespace App\Modules\AiCredits\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * M32.07 The AI credit of one business (table ai_credit_wallets, one row per
 * business). Added by hand. Changed only by
 * App\Modules\AiCredits\Support\AiCreditWallet; never below 0.
 *
 * alert_level is the last low-balance notice: null (none), low or empty.
 */
class AiCreditWalletAccount extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const LOW = 'low';

    public const EMPTY = 'empty';

    protected $table = 'ai_credit_wallets';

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
