<?php

namespace App\Modules\DiagReferrers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Models\DiagBillLine;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M77.03 One test of a bill in a reckoning, or what comes off again when it was dropped later (back), or is added when that was put right (more). Never says which test to the doctor. Support\Referrals is the only writer. Added by hand (batch 45). */
class DiagReferralLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FEE = 'fee';

    public const BACK = 'back';

    public const MORE = 'more';

    protected $table = 'diag_referral_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['base_paisa' => 'integer', 'permyriad' => 'integer', 'each_paisa' => 'integer', 'fee_paisa' => 'integer', 'stands' => 'boolean'];
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(DiagReferral::class, 'referral_id')->withoutGlobalScope('business');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(DiagBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function billLine(): BelongsTo
    {
        return $this->belongsTo(DiagBillLine::class, 'bill_line_id')->withoutGlobalScope('business');
    }
}
