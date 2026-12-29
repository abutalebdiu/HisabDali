<?php

namespace App\Modules\EventPackages\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M68.02 One line of what is in a package ("কাচ্চি বিরিয়ানি"). Added by hand (batch 40): written by App\Modules\EventPackages\Support\Packages only. */
class EventPackageItem extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];
}
