<?php

namespace App\Modules\MedReturns\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M83.04 What the company said or gave on one day. Written only by Support\Returns. Added by hand (batch 46). */
class MedReturnAnswer extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'med_return_answers';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['answered_on' => 'date:Y-m-d', 'less_paisa' => 'integer', 'cash_paisa' => 'integer'];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(MedReturn::class, 'med_return_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(MedReturnAnswerLine::class, 'answer_id')->withoutGlobalScope('business');
    }

    /** It stands as long as its voucher does. */
    public function stands(): bool
    {
        return $this->voucher !== null && $this->voucher->isPosted();
    }
}
