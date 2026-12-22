<?php

namespace App\Modules\Featured\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Featured\Support\FeaturedShow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M21.03 The link of a product in front: counts the press and goes to its page, never anywhere else. Added by hand (batch 18). */
class FeaturedPressController extends Controller
{
    public function __invoke(Request $request, string $featured): RedirectResponse
    {
        $row = FeaturedListing::query()->with('listing')->whereIn('state', [FeaturedListing::APPROVED, FeaturedListing::ENDED, FeaturedListing::STOPPED])->findOrFail($featured);

        return redirect()->to(FeaturedShow::press($row, $request))->header('X-Robots-Tag', 'noindex');
    }
}
