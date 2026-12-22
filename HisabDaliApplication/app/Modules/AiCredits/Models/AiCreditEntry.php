<?php

namespace App\Modules\AiCredits\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M32.07 One change of a business's AI credit (its credit book). Added by
 * hand. Rows are only added by App\Modules\AiCredits\Support\AiCreditWallet,
 * never changed or deleted, each with the balance after it.
 */
class AiCreditEntry extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** A pack was bought and paid. */
    public const BUY = 'buy';

    /** One AI draft. */
    public const USE = 'use';

    /** That AI draft failed. */
    public const GIVE_BACK = 'give_back';

    /** Free, from the admin. */
    public const GRANT = 'grant';

    /** Added or taken by the admin to put a mistake right. */
    public const CORRECTION = 'correction';

    /** The payment of a pack was not found after all. */
    public const PACK_CANCEL = 'pack_cancel';

    public const REASONS = [self::BUY, self::USE, self::GIVE_BACK, self::GRANT, self::CORRECTION, self::PACK_CANCEL];

    /** Entries never change, so there is no updated_at. */
    public const UPDATED_AT = null;

    protected $table = 'ai_credit_entries';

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
}
