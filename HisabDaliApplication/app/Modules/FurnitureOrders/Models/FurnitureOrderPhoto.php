<?php

namespace App\Modules\FurnitureOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M71.01 A picture of the design of an order, on the private disk (Support\OrderPhotos). Added by hand (batch 42). */
class FurnitureOrderPhoto extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected $hidden = ['path'];
}
