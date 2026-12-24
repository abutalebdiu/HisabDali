<?php

namespace App\Modules\Family\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M53.02 For whom an entry of the books of a family is (member_id, null =
 * common) and who paid it from the own pocket or gave the money (paid_by).
 * Written by Support\FamilyCosts alone; no sum stands here. Added by hand
 * (batch 32).
 */
class FamilyMark extends Model
{
    use BelongsToBusiness;

    protected $table = 'family_marks';

    protected $primaryKey = 'voucher_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'member_id')->withoutGlobalScope('business');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'paid_by')->withoutGlobalScope('business');
    }
}
