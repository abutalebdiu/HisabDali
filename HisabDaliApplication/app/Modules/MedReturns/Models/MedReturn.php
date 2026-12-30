<?php

namespace App\Modules\MedReturns\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M83.04 A paper: medicine given back to a company or distributor. Written only by Support\Returns. Added by hand (batch 46). */
class MedReturn extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'med_returns';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['given_on' => 'date:Y-m-d', 'number' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(MedReturnLine::class, 'med_return_id')->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(MedReturnAnswer::class, 'med_return_id')->withoutGlobalScope('business')->orderBy('answered_on')->orderBy('created_at');
    }

    /** It stands as long as its voucher does. */
    public function stands(): bool
    {
        return $this->voucher !== null && $this->voucher->isPosted();
    }

    public function auditType(): string
    {
        return 'med_return';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
