<?php

namespace App\Modules\DuesAssist\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M36.05 When a customer said they would pay; written only by DuesPromises. Added by hand (batch 15). */
class DuesPromise extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'dues_promises';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['promised_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'closed_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'dues_promise';
    }

    public function auditLabel(): string
    {
        return (string) $this->promised_on?->toDateString();
    }
}
