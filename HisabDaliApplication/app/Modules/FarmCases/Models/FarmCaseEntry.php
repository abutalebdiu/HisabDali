<?php

namespace App\Modules\FarmCases\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M27.04 A checked entry an expert linked to an answer, by its stable key; name is what it was called then. Added by hand (batch 25). */
class FarmCaseEntry extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'farm_case_entries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
