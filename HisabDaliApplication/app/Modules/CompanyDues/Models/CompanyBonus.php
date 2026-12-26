<?php

namespace App\Modules\CompanyDues\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M60.03 Which voucher is a commission of a company, and for which target. Whether it stands and how much it is, the voucher says. Written only by Bonuses. Added by hand (batch 36). */
class CompanyBonus extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'company_bonuses';

    protected $guarded = ['*'];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(CompanyTarget::class, 'company_target_id')->withoutGlobalScope('business');
    }
}
