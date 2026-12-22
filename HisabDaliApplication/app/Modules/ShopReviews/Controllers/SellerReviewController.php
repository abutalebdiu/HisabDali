<?php

namespace App\Modules\ShopReviews\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Requests\ReviewAnswerRequest;
use App\Modules\ShopReviews\Requests\ReviewNoteRequest;
use App\Modules\ShopReviews\Support\RatingSums;
use App\Modules\ShopReviews\Support\ReviewException;
use App\Modules\ShopReviews\Support\Reviews;
use App\Modules\ShopReviews\Support\ReviewSettings;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M20.03 Reviews of the open business's own goods: read, answer once, ask HisabDali to look. Added by hand (batch 17). */
class SellerReviewController extends Controller
{
    public const TABS = ['to_answer', 'all', 'reported', 'hidden'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $counts = collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all();
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($counts['to_answer'] > 0 ? 'to_answer' : 'all');

        return view('shop_reviews::panel.index', [
            'reviews' => $reviews = $this->of($tab)->search($search)->with(['photos', 'line', 'order'])->orderByDesc('written_at')->orderByDesc('id')->paginate((int) ReviewSettings::get('per_page'))->withQueryString(),
            'returned' => Reviews::returned($reviews),
            'sum' => RatingSums::ofShop(CurrentBusiness::get()),
            'tab' => $tab, 'counts' => $counts, 'search' => $search,
        ]);
    }

    public function answer(ReviewAnswerRequest $request, string $review): RedirectResponse
    {
        return $this->act($review, 'answered', fn (ShopReview $row) => Reviews::answer($row, (string) $request->validated('answer'), $request->user()?->getKey()));
    }

    public function report(ReviewNoteRequest $request, string $review): RedirectResponse
    {
        return $this->act($review, 'reported', fn (ShopReview $row) => Reviews::report($row, (string) $request->validated('reason'), (string) $request->validated('note'), $request->user()?->getKey()));
    }

    private function act(string $id, string $done, Closure $step): RedirectResponse
    {
        $row = ShopReview::query()->ofSeller(CurrentBusiness::get())->findOrFail($id);

        try {
            $step($row);
        } catch (ReviewException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        }

        return back()->with('success', __('shop_review.done.'.$done));
    }

    private function of(string $tab)
    {
        $rows = ShopReview::query()->ofSeller(CurrentBusiness::get());

        return match ($tab) {
            'to_answer' => $rows->whereNull('answer')->whereNull('hidden_at'),
            'reported' => $rows->whereNotNull('report_state'),
            'hidden' => $rows->whereNotNull('hidden_at'),
            default => $rows,
        };
    }
}
