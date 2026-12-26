<?php

namespace App\Modules\PoultryDaily\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M57.02 What a farm chose for its daily sheet; read and written by Support\FarmChoices. Added by hand (batch 35). */
class PoultryFarm extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'poultry_farms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['bag_kg' => 'float', 'notice' => 'boolean'];
    }
}
