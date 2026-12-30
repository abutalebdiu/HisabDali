<?php

namespace App\Modules\GarageReminders\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M84.05 What a customer said about SMS of the garage. Written only by Support\Consents. Added by hand (batch 47). */
class GarageConsent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['agreed' => 'boolean', 'asked_at' => 'immutable_datetime'];
    }
}
