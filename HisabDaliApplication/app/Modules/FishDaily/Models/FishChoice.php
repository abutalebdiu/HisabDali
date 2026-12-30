<?php

namespace App\Modules\FishDaily\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M85.03 What a fish farm chose for its daily sheet; read and written by Support\FarmChoices. Added by hand (batch 47). */
class FishChoice extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_choices';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['bag_kg' => 'float', 'notice' => 'boolean'];
    }
}
