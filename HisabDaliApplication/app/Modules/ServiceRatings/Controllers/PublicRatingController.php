<?php

namespace App\Modules\ServiceRatings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceRatings\Support\Ratings;
use App\Support\BanglaInput;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M81.12 All ratings of a provider (/services/providers/{slug}/ratings); hidden ones stand there with their reason. Added by hand (batch 24). */
class PublicRatingController extends Controller
{
    public function index(Request $request, string $slug): View
    {
        $provider = Provider::query()->seen()->where('slug', $slug)->firstOrFail();
        $asked = is_string($request->query('stars')) ? (string) BanglaInput::digits($request->query('stars')) : '';
        $stars = preg_match('/^[1-5]$/', $asked) === 1 ? (int) $asked : null;

        return view('service_ratings::site.list', ['provider' => $provider, 'stars' => $stars, 'figure' => Ratings::of($provider), 'spread' => Ratings::spread((string) $provider->getKey()), 'ratings' => Ratings::list((string) $provider->getKey(), $stars)]);
    }
}
