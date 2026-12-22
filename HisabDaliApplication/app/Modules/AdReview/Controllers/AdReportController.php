<?php

namespace App\Modules\AdReview\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdReview\Requests\AdReportRequest;
use App\Modules\AdReview\Support\AdReports;
use App\Modules\AdReview\Support\AdReviewException;
use App\Modules\Classifieds\Models\Ad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M80.08 Reporting an ad (/ads/{slug}/report), for somebody signed in with a proved number. Only ads that everybody sees. Added by hand (batch 20). */
class AdReportController extends Controller
{
    public function create(Request $request, string $slug): Response
    {
        $ad = $this->shown($slug);

        return response()->view('ad_review::site.report', [
            'ad' => $ad, 'mine' => (string) $ad->user_id === (string) $request->user()->getKey(), 'told' => AdReports::byPerson($ad, $request->user()),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(AdReportRequest $request, string $slug): RedirectResponse
    {
        try {
            AdReports::report($request->user(), $this->shown($slug), (string) $request->validated('reason'), $request->validated('note'));
        } catch (AdReviewException $e) {
            // Pressed twice: it is in, and nothing is wrong.
            return $e->reason === 'twice' ? redirect()->route('ads.reported', $slug) : redirect()->route('ads.report', $slug)->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('ads.reported', $slug);
    }

    /** A page of its own: the ad itself may be hidden from now on. */
    public function done(string $slug): View
    {
        return view('ad_review::site.reported');
    }

    private function shown(string $slug): Ad
    {
        return Ad::query()->shown()->where('slug', $slug)->with('category')->firstOrFail();
    }
}
