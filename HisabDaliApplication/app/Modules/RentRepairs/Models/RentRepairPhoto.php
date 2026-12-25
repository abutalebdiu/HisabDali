<?php

namespace App\Modules\RentRepairs\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M55.06 Where the encrypted picture of a repair lies (Support\RepairPhotos writes it). Added by hand (batch 34). */
class RentRepairPhoto extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['before', 'after'];

    public $timestamps = false;

    protected $table = 'rent_repair_photos';

    protected $guarded = ['*'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
