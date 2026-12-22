<?php

namespace App\Modules\ShopReviews\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopOrders\Support\OrderAccess;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Requests\ReviewRequest;
use App\Modules\ShopReviews\Requests\SellerRatingRequest;
use App\Modules\ShopReviews\Support\ReviewException;
use App\Modules\ShopReviews\Support\Reviews;
use App\Modules\ShopReviews\Support\ReviewSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M20.03 The buyer: reviews of one seller's part of their order (a visitor
 * as well, OrderAccess), and with an account the list of what is still to
 * review and what was written. Added by hand (batch 17).
 */
class BuyerReviewController extends Controller
{
    /** "আমার রিভিউ". */
    public function index(Request $request): View
    {
        $user = $request->user();
        $waiting = SellerOrder::query()->withoutGlobalScope('business')->where('buyer_user_id', $user->getKey())->whereNotNull('shop_order_id')
            ->whereIn('state', SellerOrder::SOLD)->where('delivered_at', '>', now()->subDays((int) ReviewSettings::get('write_days')))
            ->with(['shopOrder', 'business', 'lines'])->orderByDesc('delivered_at')->limit(50)->get();
        $done = ShopReview::query()->whereIn('seller_order_id', $waiting->modelKeys())->pluck('seller_order_line_id')->all();

        return view('shop_reviews::site.index', [
            'waiting' => $waiting->filter(fn (SellerOrder $o) => $o->takenLines()->whereNotIn('id', $done)->isNotEmpty() && Reviews::whyNot($o) === null)->values(),
            'done' => $done,
            'reviews' => $reviews = ShopReview::query()->where('user_id', $user->getKey())->with(['photos', 'line', 'order.shopOrder', 'business'])->orderByDesc('written_at')->orderByDesc('id')->paginate((int) ReviewSettings::get('per_page')),
            'returned' => Reviews::returned($reviews),
            'reminds' => Reviews::reminds($user),
        ]);
    }

    public function reminder(Request $request): RedirectResponse
    {
        Reviews::setReminder($request->user(), $request->boolean('remind'));

        return redirect()->route('account.reviews')->with('status', __('shop_review.done.reminder_'.($request->boolean('remind') ? 'on' : 'off')));
    }

    /** The page with a form for each line, and the seller's stars. */
    public function show(string $number, string $part): Response
    {
        $order = OrderAccess::find($number);
        $row = OrderAccess::part($number, $part);

        return response()->view('shop_reviews::site.order', [
            'order' => $order, 'part' => $row, 'why' => Reviews::whyNot($row),
            'reviews' => $reviews = Reviews::of($row), 'returned' => Reviews::returned($reviews), 'rating' => Reviews::ratingOf($row),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function save(ReviewRequest $request, string $number, string $part, string $line): RedirectResponse
    {
        return $this->act($number, $part, 'l-'.$line, 'written', fn (SellerOrder $row) => Reviews::write($row, $line, (int) $request->validated('stars'), $request->validated('body'),
            $request->photos(), array_values((array) $request->validated('drop', []))));
    }

    public function rate(SellerRatingRequest $request, string $number, string $part): RedirectResponse
    {
        return $this->act($number, $part, 'seller', 'rated', fn (SellerOrder $row) => Reviews::rate($row, $request->stars()));
    }

    private function act(string $number, string $part, string $anchor, string $done, Closure $step): RedirectResponse
    {
        $row = OrderAccess::part($number, $part);
        $to = redirect()->to(route('shop.order.review', [$number, $part]).'#'.$anchor);

        try {
            $step($row);
        } catch (ReviewException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('status', __('shop_review.done.'.$done));
    }
}
