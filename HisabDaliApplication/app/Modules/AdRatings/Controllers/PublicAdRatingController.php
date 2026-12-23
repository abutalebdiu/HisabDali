<?php

namespace App\Modules\AdRatings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdRatings\Support\AdRatings;
use App\Modules\AdRatings\Support\AdRatingSums;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use Illuminate\View\View;

/** M80.15 All opinions about one person who posts ads (/ads/u/{id}/opinions), also when they have no ad on show now; a 404 for somebody hidden or shut out. Added by hand (batch 24). */
class PublicAdRatingController extends Controller
{
    public function index(string $user): View
    {
        abort_unless((bool) AdSettings::get('ratings_on'), 404);
        $name = AdRatings::nameOf($user);
        $sum = AdRatingSums::of($user);
        abort_if($name === null || $sum->ratings + $sum->hidden === 0, 404);

        return view('ad_ratings::site.person', [
            'name' => $name, 'sum' => $sum, 'ratings' => AdRatings::ofPerson($user), 'user' => $user, 'hasAds' => Ad::query()->shown()->where('ads.user_id', $user)->exists(),
        ]);
    }
}
