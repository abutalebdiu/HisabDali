<?php

namespace App\Modules\VetVaccines\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M78.03 What the owner of an animal said about SMS from this clinic. Written only by Support\Consents. Added by hand (batch 45). */
class VetConsent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'vet_consents';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['agreed' => 'boolean', 'asked_at' => 'immutable_datetime'];
    }
}
