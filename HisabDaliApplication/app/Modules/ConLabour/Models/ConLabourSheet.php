<?php

namespace App\Modules\ConLabour\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M45.03 One saved sheet of a day and a site. Written only by Support\Sheets. Added by hand (batch 28). */
class ConLabourSheet extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_labour_sheets';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['worked_on' => 'date:Y-m-d'];
    }
}
