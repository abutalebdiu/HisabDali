<?php

namespace App\Modules\DiagTests\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M77.01 What a test costs from a day on. Written by Support\Tests only. Added by hand (batch 45). */
class DiagTestPrice extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'diag_test_prices';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'starts_on' => 'date:Y-m-d'];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(DiagTest::class, 'test_id')->withoutGlobalScope('business');
    }
}
