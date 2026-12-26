<?php

namespace App\Modules\DairyCows\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M58.01 One more picture of a cow, on the private disk. Written only by Support\CowPhotos. Added by hand (batch 35). */
class DairyCowPhoto extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'dairy_cow_photos';

    protected $guarded = ['*'];

    protected $hidden = ['path'];
}
