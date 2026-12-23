<?php

namespace App\Modules\VehicleIncidents\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M37.06 One encrypted picture of an incident, or of a paper of it. Written only by Support\IncidentPhotos. Added by hand (batch 24). */
class VehicleIncidentPhoto extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SCENE = 'scene';

    /** Needs transport.vehicle.incident.manage to be seen. */
    public const PAPER = 'paper';

    public const KINDS = [self::SCENE, self::PAPER];

    public const UPDATED_AT = null;

    protected $table = 'vehicle_incident_photos';

    protected $guarded = ['*'];

    protected $hidden = ['file_path', 'file_hash'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
