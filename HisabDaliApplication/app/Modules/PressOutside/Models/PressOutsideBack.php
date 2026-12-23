<?php

namespace App\Modules\PressOutside\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M46.05 What came back of a row on one day. Added by hand (batch 29). */
class PressOutsideBack extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'press_outside_backs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'good' => 'integer', 'spoilt' => 'integer', 'undone_at' => 'datetime'];
    }

    public function row(): BelongsTo
    {
        return $this->belongsTo(PressOutsideRow::class, 'row_id')->withoutGlobalScope('business');
    }
}
