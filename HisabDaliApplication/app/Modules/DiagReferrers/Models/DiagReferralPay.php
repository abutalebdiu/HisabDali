<?php

namespace App\Modules\DiagReferrers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M77.03 Money given to a referring doctor. Support\Referrals is the only writer. Added by hand (batch 45). */
class DiagReferralPay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const GIVEN = 'given';

    public const UNDONE = 'undone';

    protected $table = 'diag_referral_pays';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::GIVEN];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'paisa' => 'integer'];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(DiagReferrer::class, 'referrer_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return $this->state === self::GIVEN;
    }

    public function auditType(): string
    {
        return 'diag_referral_pay';
    }

    public function auditLabel(): string
    {
        return $this->day->toDateString();
    }
}
