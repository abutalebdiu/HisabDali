<?php

namespace App\Modules\LaundryClaims\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M43.05 One payment (voucher LM-...) for a claim: money, or put on the customer's account. Written only by App\Modules\LaundryClaims\Support\Claims. Added by hand (batch 27). */
class LaundryClaimPayment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['money_paisa' => 'integer', 'credit_paisa' => 'integer'];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(LaundryClaim::class, 'claim_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }
}
