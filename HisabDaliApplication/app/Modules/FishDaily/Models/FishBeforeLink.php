<?php

namespace App\Modules\FishDaily\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M85.03 Work or a cost on a pond without fish that was for this cycle. Written only by Support\BeforeFish. Added by hand (batch 47). */
class FishBeforeLink extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fish_before_links';

    protected $guarded = ['*'];
}
