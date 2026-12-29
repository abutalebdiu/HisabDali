<?php

namespace App\Modules\DiagReferrers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M77.03 One reckoning for one referring doctor. Support\Referrals is the only writer. Added by hand (batch 45). */
class DiagReferral extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OWED = 'owed';

    public const UNDONE = 'undone';

    protected $table = 'diag_referrals';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OWED];

    protected function casts(): array
    {
        return ['from_day' => 'date:Y-m-d', 'until_day' => 'date:Y-m-d', 'total_paisa' => 'integer'];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(DiagReferrer::class, 'referrer_id')->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DiagReferralLine::class, 'referral_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return $this->state === self::OWED;
    }

    public function auditType(): string
    {
        return 'diag_referral';
    }

    public function auditLabel(): string
    {
        return $this->until_day->toDateString();
    }
}
