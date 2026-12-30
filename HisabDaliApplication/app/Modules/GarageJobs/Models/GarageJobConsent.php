<?php

namespace App\Modules\GarageJobs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** M84.02 What the customer agreed to, who said it and how. Never changed or deleted: more work gets a new row. Written by App\Modules\GarageJobs\Support\Consents. Added by hand (batch 47). */
class GarageJobConsent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HOW = ['here', 'phone', 'message', 'paper'];

    public $timestamps = false;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A consent is never changed.'));
        static::deleting(fn () => throw new LogicException('A consent is never deleted.'));
    }

    protected function casts(): array
    {
        return ['agreed_paisa' => 'integer', 'estimate_paisa' => 'integer', 'said_on' => 'date:Y-m-d', 'with_vat' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
