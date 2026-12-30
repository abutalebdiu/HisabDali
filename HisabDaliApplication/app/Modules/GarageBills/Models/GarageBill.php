<?php

namespace App\Modules\GarageBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\GarageJobs\Models\GarageJob;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M84.03 The bill of a job card; the money is the sale (voucher). Written by App\Modules\GarageBills\Support\JobMoney. Added by hand (batch 47). */
class GarageBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const REVERSED = 'reversed';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['given_on' => 'date:Y-m-d', 'reversed_at' => 'immutable_datetime'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(GarageJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** What each line came to, after discount and without VAT. */
    public function lines(): HasMany
    {
        return $this->hasMany(GarageBillLine::class, 'bill_id')->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function stands(): bool
    {
        return $this->state === self::OPEN;
    }
}
