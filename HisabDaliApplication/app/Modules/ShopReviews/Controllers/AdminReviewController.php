<?php

namespace App\Modules\ShopReviews\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Requests\ReviewNoteRequest;
use App\Modules\ShopReviews\Requests\ReviewSettingsRequest;
use App\Modules\ShopReviews\Support\ReviewException;
use App\Modules\ShopReviews\Support\ReviewPhotos;
use App\Modules\ShopReviews\Support\Reviews;
use App\Modules\ShopReviews\Support\ReviewSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M20.03 HisabDali's side of reviews (/admin/reviews): what sellers asked to look at, one review with its earlier texts, keep, hide with a reason, show again, and the limits. Added by hand (batch 17). */
class AdminReviewController extends Controller
{
    public const TABS = ['asked', 'hidden', 'all'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($search === '' ? 'asked' : 'all');

        return view('shop_reviews::admin.index', [
            'reviews' => $this->of($tab)->search($search)->with(['line', 'order', 'business'])->orderBy($tab === 'asked' ? 'reported_at' : 'written_at', $tab === 'asked' ? 'asc' : 'desc')->orderBy('id')
                ->paginate((int) ReviewSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'search' => $search, 'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all(),
        ]);
    }

    public function show(string $review): View
    {
        $row = ShopReview::query()->with(['photos', 'versions', 'line', 'order.shopOrder', 'business', 'listing'])->findOrFail($review);

        return view('shop_reviews::admin.show', ['review' => $row, 'returned' => Reviews::returned([$row])]);
    }

    public function keep(ReviewNoteRequest $request, string $review): RedirectResponse
    {
        return $this->act($request, $review, 'kept', fn (ShopReview $row, string $note, string $adminId) => Reviews::keep($row, $note, $adminId));
    }

    public function hide(ReviewNoteRequest $request, string $review): RedirectResponse
    {
        return $this->act($request, $review, 'hidden', fn (ShopReview $row, string $note, string $adminId) => Reviews::hide($row, (string) $request->validated('reason'), $note, $adminId));
    }

    public function showAgain(ReviewNoteRequest $request, string $review): RedirectResponse
    {
        return $this->act($request, $review, 'shown_again', fn (ShopReview $row, string $note, string $adminId) => Reviews::showAgain($row, $note, $adminId));
    }

    public function photo(string $review, string $photo, string $size): FileResponse
    {
        return ReviewPhotos::show(ShopReview::query()->findOrFail($review), $photo, $size, hidden: true);
    }

    public function settings(): View
    {
        return view('shop_reviews::admin.settings', ['settings' => ReviewSettings::all(), 'defaults' => ReviewSettings::defaults()]);
    }

    public function saveSettings(ReviewSettingsRequest $request): RedirectResponse
    {
        ReviewSettings::save($request->values());

        return redirect()->route('admin.reviews.settings')->with('success', __('shop_review.settings.saved'));
    }

    private function of(string $tab)
    {
        return match ($tab) {
            'asked' => ShopReview::query()->where('report_state', ShopReview::ASKED),
            'hidden' => ShopReview::query()->whereNotNull('hidden_at'),
            default => ShopReview::query(),
        };
    }

    private function act(ReviewNoteRequest $request, string $id, string $done, Closure $step): RedirectResponse
    {
        $row = ShopReview::query()->findOrFail($id);
        $to = redirect()->route('admin.reviews.show', $row->getKey());

        try {
            $step($row, (string) $request->validated('note'), (string) $request->user('admin')->getKey());
        } catch (ReviewException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('shop_review.done.'.$done));
    }
}
