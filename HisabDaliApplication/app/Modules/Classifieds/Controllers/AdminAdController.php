<?php

namespace App\Modules\Classifieds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classifieds\Support\AdPhotos;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * M80.02 Pictures of sent ads for an admin. The queue and one ad with its
 * decisions are App\Modules\AdReview (M80.07, batch 20), the rules and limits
 * AdSettingsController (M80.14). Added by hand (batch 19).
 */
class AdminAdController extends Controller
{
    public function photo(string $ad, string $photo, string $size): FileResponse
    {
        return AdPhotos::showSent($ad, $photo, $size);
    }
}
