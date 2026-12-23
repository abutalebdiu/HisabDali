<?php

namespace App\Modules\TravelReminders\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M44.06 What a customer said about SMS from this agency. Written only by Consents. Added by hand (batch 28). */
class TravelConsent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['agreed' => 'boolean', 'asked_at' => 'immutable_datetime'];
    }
}
