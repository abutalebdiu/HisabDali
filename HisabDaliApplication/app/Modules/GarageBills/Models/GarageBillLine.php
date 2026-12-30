<?php

namespace App\Modules\GarageBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.03 One line of a bill: labour, a part of the own stock or one from outside, and what the customer pays for it (net_paisa: after discount, without VAT). Written by App\Modules\GarageBills\Support\JobMoney; the commission of the mechanics is counted from it. Added by hand (batch 47). */
class GarageBillLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const LABOUR = 'labour';

    public const PART = 'part';

    public const OUTSIDE = 'outside';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rate_paisa' => 'integer', 'net_paisa' => 'integer', 'line_no' => 'integer', 'free' => 'boolean'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(GarageBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function jobLine(): BelongsTo
    {
        return $this->belongsTo(GarageJobLine::class, 'job_line_id')->withoutGlobalScope('business');
    }

    public function qtyText(): string
    {
        return Display::quantity((string) $this->qty);
    }
}
