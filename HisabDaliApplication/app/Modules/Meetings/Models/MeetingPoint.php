<?php

namespace App\Modules\Meetings\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M49.06 One point of the agenda and what was said about it; written by Support\Meetings only. Added by hand (batch 31). */
class MeetingPoint extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'meeting_points';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }
}
