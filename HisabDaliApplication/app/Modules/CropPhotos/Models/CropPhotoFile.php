<?php

namespace App\Modules\CropPhotos\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M27.01 One private picture of a look at a plant; the file is on the private disk (PlantPictures). Added by hand (batch 25). */
class CropPhotoFile extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'crop_photo_files';

    protected $guarded = ['*'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['page' => 'integer', 'size_bytes' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }
}
