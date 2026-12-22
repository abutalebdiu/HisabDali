<?php

namespace App\Modules\Drivers\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M37.02 One encrypted picture of a driver: photo, NID, licence, or a guarantor's paper. Written only by DriverPapers. Added by hand (batch 21). */
class DriverPaper extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PHOTO = 'photo';

    public const GUARANTOR = 'guarantor_paper';

    /** The driver's own; all but the photo need transport.vehicle.driver.kyc to be seen. */
    public const OWN = [self::PHOTO, 'nid_front', 'nid_back', 'licence_front', 'licence_back'];

    public const UPDATED_AT = null;

    protected $table = 'driver_papers';

    protected $guarded = ['*'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
