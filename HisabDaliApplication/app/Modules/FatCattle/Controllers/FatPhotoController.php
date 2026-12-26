<?php

namespace App\Modules\FatCattle\Controllers;

use App\Modules\DairyCows\Controllers\DairyCowPhotoController;

/** M59.01 Up to six pictures of an animal: DairyCows\Support\CowPhotos with the routes of this farm. Added by hand (batch 36). */
class FatPhotoController extends DairyCowPhotoController
{
    protected const HOME = 'panel.fat_cattle';
}
