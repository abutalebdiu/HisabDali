<?php

namespace App\Modules\FarmCases\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M27.04 A private picture of a question; the file is on the private disk (PlantPictures). Added by hand (batch 25). */
class FarmCasePhoto extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'farm_case_photos';

    protected $guarded = ['*'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'created_at' => 'datetime'];
    }
}
