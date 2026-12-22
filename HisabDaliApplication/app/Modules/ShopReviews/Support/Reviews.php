<?php

namespace App\Modules\ShopReviews\Support;

use App\Models\Membership;
use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Modules\ShopReviews\Models\SellerRating;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Models\ShopReviewPhoto;
use App\Modules\ShopReviews\Models\ShopReviewVersion;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M20.03 Verified reviews: the only place that writes one or changes its
 * state.
 *
 *  - only somebody who got the goods, from their own order, within
 *    write_days; one review for each line and one set of stars for the
 *    seller for each part. Nobody reviews a shop they belong to, not as a
 *    visitor with a member's mobile either;
 *  - the buyer may change it for edit_days; what stood there is kept;
 *  - the seller answers once and may once ask HisabDali to look at it, for
 *    one of three reasons. Few stars are no reason;
 *  - it is never deleted. An admin can hide it with a reason, which then
 *    stands in its place, is counted in public, and can be taken back
 *    ("আসল review platform গোপনে মুছতে পারবে না", Plan 01, M20).
 *
 * Whose order it is is decided by OrderAccess, before this is called.
 * Added by hand (batch 17).
 */
final class Reviews
{
    // ------------------------------------------------------------- the buyer

    /** Why the buyer cannot review this part (lang shop_review.errors.*), or null when they can. */
    public static function whyNot(SellerOrder $order): ?string
    {
        return match (true) {
            ! $order->isSold() || $order->delivered_at === null => 'not_got',
            $order->delivered_at->copy()->addDays((int) ReviewSettings::get('write_days'))->isPast() => 'too_late',
            self::isOwnShop($order) => 'own_shop',
            default => null,
        };
    }

    public static function mayChange(ShopReview $review): bool
    {
        return ! $review->isHidden() && $review->written_at->copy()->addDays((int) ReviewSettings::get('edit_days'))->isFuture();
    }

    /** Reviews of one seller's part by the line they are about. @return Collection<string, ShopReview> */
    public static function of(SellerOrder $order): Collection
    {
        return ShopReview::query()->where('seller_order_id', $order->getKey())->with('photos')->get()->keyBy(fn (ShopReview $r) => (string) $r->seller_order_line_id);
    }

    public static function ratingOf(SellerOrder $order): ?SellerRating
    {
        return SellerRating::query()->where('seller_order_id', $order->getKey())->first();
    }

    /**
     * The buyer's review of one line: a new one, or the one there changed.
     *
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $drop  pictures of it to take off
     *
     * @throws ReviewException
     */
    public static function write(SellerOrder $order, string $lineId, int $stars, ?string $body, array $files, array $drop): ShopReview
    {
        /** @var SellerOrderLine|null $line */
        $line = $order->takenLines()->firstWhere('id', $lineId);

        if ($line === null) {
            throw new ReviewException('no_line');
        }

        $body = filled($body) ? trim((string) $body) : null;
        $new = ReviewPhotos::store(array_slice($files, 0, (int) ReviewSettings::get('photos')));

        try {
            return DB::transaction(function () use ($order, $line, $stars, $body, $new, $drop) {
                RatingSums::lock((string) $order->business_id);
                $row = ShopReview::query()->where('seller_order_line_id', $line->getKey())->lockForUpdate()->first();
                $first = $row === null;

                if ($first && ($why = self::whyNot($order)) !== null) {
                    throw new ReviewException($why, ['days' => Display::number((int) ReviewSettings::get('write_days'))]);
                }

                if (! $first && ! self::mayChange($row)) {
                    throw new ReviewException($row->isHidden() ? 'is_hidden' : 'change_late', ['days' => Display::number((int) ReviewSettings::get('edit_days'))]);
                }

                $gone = $first ? collect() : $row->photos()->whereKey($drop)->get();
                $have = $first ? 0 : $row->photos()->count();

                if ($have - $gone->count() + count($new) > (int) ReviewSettings::get('photos')) {
                    throw new ReviewException('photos', ['max' => Display::number((int) ReviewSettings::get('photos'))], 'photos');
                }

                if ($first) {
                    $row = new ShopReview;
                    $row->forceFill([
                        'business_id' => $order->business_id, 'seller_order_id' => $order->getKey(), 'seller_order_line_id' => $line->getKey(), 'online_listing_id' => $line->online_listing_id,
                        'user_id' => $order->buyer_user_id, 'shown_name' => self::firstName((string) $order->buyer_name), 'district' => $order->buyer_district, 'stars' => $stars, 'body' => $body, 'written_at' => now(),
                    ])->save();
                } elseif ($row->stars !== $stars || $row->body !== $body || $gone->isNotEmpty() || $new !== []) {
                    (new ShopReviewVersion)->forceFill([
                        'shop_review_id' => $row->getKey(), 'stars' => $row->stars, 'body' => $row->body, 'photos' => $have, 'written_at' => $row->changed_at ?? $row->written_at, 'created_at' => now(),
                    ])->save();
                    $row->forceFill(['stars' => $stars, 'body' => $body, 'changed_at' => now()])->save();
                } else {
                    return $row;
                }

                ReviewPhotos::attach($row, $new);

                if ($gone->isNotEmpty()) {
                    ShopReviewPhoto::query()->whereKey($gone->modelKeys())->delete();
                    DB::afterCommit(fn () => ReviewPhotos::remove($gone->map(fn (ShopReviewPhoto $p) => $p->only(['path', 'thumb_path']))->all()));
                }

                RatingSums::work((string) $row->business_id, (string) $row->online_listing_id);
                self::audit($row, $first ? 'written' : 'changed', ['stars' => $stars]);
                DB::afterCommit(fn () => ReviewNotices::seller($row, $first ? 'written' : 'changed', $first ? '' : (string) $row->changed_at?->timestamp));

                return $row;
            });
        } catch (\Throwable $e) {
            ReviewPhotos::remove($new);

            throw $e;
        }
    }

    /**
     * Stars for the seller, once for the part; changed as long as a review.
     *
     * @param  array{as_described: int, sending: int, talking: int}  $stars
     *
     * @throws ReviewException
     */
    public static function rate(SellerOrder $order, array $stars): SellerRating
    {
        return DB::transaction(function () use ($order, $stars) {
            RatingSums::lock((string) $order->business_id);
            $row = self::ratingOf($order);

            if ($row === null && ($why = self::whyNot($order)) !== null) {
                throw new ReviewException($why, ['days' => Display::number((int) ReviewSettings::get('write_days'))]);
            }

            if ($row !== null && ! self::mayChangeRating($row)) {
                throw new ReviewException('change_late', ['days' => Display::number((int) ReviewSettings::get('edit_days'))]);
            }

            $row ??= (new SellerRating)->forceFill(['business_id' => $order->business_id, 'seller_order_id' => $order->getKey(), 'user_id' => $order->buyer_user_id]);
            $row->forceFill(array_intersect_key($stars, array_flip(SellerRating::PARTS)))->save();
            RatingSums::work((string) $order->business_id, null);

            return $row;
        });
    }

    public static function mayChangeRating(SellerRating $rating): bool
    {
        return $rating->created_at->copy()->addDays((int) ReviewSettings::get('edit_days'))->isFuture();
    }

    // ------------------------------------------------------------ the seller

    /** The seller's one answer; everybody reads it under the review. */
    public static function answer(ShopReview $review, string $words, ?string $userId): ShopReview
    {
        return self::move($review, function (ShopReview $row) use ($words, $userId) {
            if ($row->answer !== null || $row->isHidden()) {
                throw new ReviewException($row->isHidden() ? 'is_hidden' : 'answered', [], 'answer');
            }

            $row->forceFill(['answer' => $words, 'answered_by' => $userId, 'answered_at' => now()])->save();
            self::audit($row, 'answered');
            DB::afterCommit(fn () => ReviewNotices::buyer($row, 'answered'));
        });
    }

    /** The seller asks HisabDali to look at it, once. */
    public static function report(ShopReview $review, string $reason, string $note, ?string $userId): ShopReview
    {
        return self::move($review, function (ShopReview $row) use ($reason, $note, $userId) {
            if ($row->report_state !== null || $row->isHidden()) {
                throw new ReviewException($row->isHidden() ? 'is_hidden' : 'reported', [], 'reason');
            }

            $row->forceFill(['report_state' => ShopReview::ASKED, 'report_reason' => $reason, 'report_note' => $note, 'reported_by' => $userId, 'reported_at' => now()])->save();
            self::audit($row, 'reported', ['reason' => $reason]);
            DB::afterCommit(fn () => ReviewNotices::support($row));
        });
    }

    // ------------------------------------------------------------- HisabDali

    /** Looked at, and it stays. The seller reads the words. */
    public static function keep(ShopReview $review, string $note, string $adminId): ShopReview
    {
        return self::move($review, function (ShopReview $row) use ($note, $adminId) {
            if ($row->report_state !== ShopReview::ASKED) {
                throw new ReviewException('not_reported', [], 'note');
            }

            self::notOwn($row, $adminId);
            $row->forceFill(['report_state' => ShopReview::KEPT, 'decision_note' => $note, 'decided_by' => $adminId, 'decided_at' => now()])->save();
            self::audit($row, 'kept', ['note' => $note]);
            DB::afterCommit(fn () => ReviewNotices::seller($row, 'kept'));
        });
    }

    /** Taken out of sight, with a reason that everybody reads in its place. */
    public static function hide(ShopReview $review, string $reason, string $note, string $adminId): ShopReview
    {
        return self::move($review, function (ShopReview $row) use ($reason, $note, $adminId) {
            if ($row->isHidden()) {
                throw new ReviewException('is_hidden', [], 'note');
            }

            self::notOwn($row, $adminId);
            $row->forceFill([
                'hidden_at' => now(), 'hidden_reason' => $reason, 'decision_note' => $note, 'decided_by' => $adminId, 'decided_at' => now(),
                'report_state' => $row->report_state === null ? null : ShopReview::HID,
            ])->save();
            RatingSums::work((string) $row->business_id, (string) $row->online_listing_id);
            self::audit($row, 'hidden', ['reason' => $reason, 'note' => $note]);
            DB::afterCommit(function () use ($row) {
                ReviewNotices::seller($row, 'hidden', (string) $row->hidden_at->timestamp);
                ReviewNotices::buyer($row, 'hidden', (string) $row->hidden_at->timestamp);
            });
        });
    }

    /** It was hidden wrongly: everybody sees it again. */
    public static function showAgain(ShopReview $review, string $note, string $adminId): ShopReview
    {
        return self::move($review, function (ShopReview $row) use ($note, $adminId) {
            if (! $row->isHidden()) {
                throw new ReviewException('not_hidden', [], 'note');
            }

            self::notOwn($row, $adminId);
            $row->forceFill([
                'hidden_at' => null, 'hidden_reason' => null, 'decision_note' => $note, 'decided_by' => $adminId, 'decided_at' => now(),
                'report_state' => $row->report_state === null ? null : ShopReview::KEPT,
            ])->save();
            RatingSums::work((string) $row->business_id, (string) $row->online_listing_id);
            self::audit($row, 'shown_again', ['note' => $note]);
            DB::afterCommit(function () use ($row) {
                ReviewNotices::seller($row, 'shown_again', (string) $row->decided_at->timestamp);
                ReviewNotices::buyer($row, 'shown_again', (string) $row->decided_at->timestamp);
            });
        });
    }

    // -------------------------------------------------------------- everybody

    /** Reviews of a product as everybody reads them, hidden ones in their place. A choice of stars finds only the shown ones. */
    public static function ofListing(OnlineListing $listing, ?int $stars = null, ?int $perPage = null): LengthAwarePaginator
    {
        return self::page(ShopReview::query()->where('online_listing_id', $listing->getKey()), $stars, $perPage);
    }

    public static function ofShop(string $businessId, ?int $stars = null, ?int $perPage = null): LengthAwarePaginator
    {
        return self::page(ShopReview::query()->where('business_id', $businessId), $stars, $perPage);
    }

    /**
     * Which of these are about goods that went back later; the review stays,
     * with a mark.
     *
     * @param  iterable<ShopReview>  $reviews
     * @return array<string, true> line id => true
     */
    public static function returned(iterable $reviews): array
    {
        // A page of a list is Arrayable: collect() would take its page numbers.
        $lines = collect($reviews instanceof LengthAwarePaginator ? $reviews->items() : $reviews)->pluck('seller_order_line_id')->all();

        return $lines === [] ? [] : DB::table('order_return_lines as l')->join('order_returns as r', 'r.id', '=', 'l.order_return_id')
            ->where('r.state', OrderReturn::DONE)->whereIn('l.seller_order_line_id', $lines)->pluck('l.seller_order_line_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** The account is deleted (AccountDeletion, inside its transaction): the reviews stay, without the person and without their photos. */
    public static function forget(User $user): void
    {
        $photos = ShopReviewPhoto::query()->whereIn('shop_review_id', ShopReview::query()->where('user_id', $user->getKey())->select('id'));
        $files = $photos->get()->map(fn (ShopReviewPhoto $p) => $p->only(['path', 'thumb_path']))->all();
        $photos->delete();
        DB::table('shop_reviews')->where('user_id', $user->getKey())->update(['shown_name' => '', 'district' => null]);
        DB::table('review_reminder_stops')->where('user_id', $user->getKey())->delete();
        DB::afterCommit(fn () => ReviewPhotos::remove($files));
    }

    // ---------------------------------------------------------- the reminder

    /** Does this person want to be reminded? */
    public static function reminds(User $user): bool
    {
        return ! DB::table('review_reminder_stops')->where('user_id', $user->getKey())->exists();
    }

    public static function setReminder(User $user, bool $on): void
    {
        $on
            ? DB::table('review_reminder_stops')->where('user_id', $user->getKey())->delete()
            : DB::table('review_reminder_stops')->insertOrIgnore(['user_id' => $user->getKey(), 'created_at' => now()]);
    }

    /**
     * The daily job: one note in the app for each seller's part whose buyer
     * has the goods for remind_days and wrote nothing. Not when the goods
     * went back or are complained about, and never twice (Notify's key).
     */
    public static function remind(): int
    {
        $days = (int) ReviewSettings::get('remind_days');

        if ($days < 1) {
            return 0;
        }

        $sent = 0;
        SellerOrder::query()->withoutGlobalScope('business')->whereIn('state', SellerOrder::SOLD)->whereNotNull('buyer_user_id')->whereNotNull('shop_order_id')
            ->whereBetween('delivered_at', [now()->subDays($days + (int) ReviewSettings::get('remind_window')), now()->subDays($days)])
            ->whereNotIn('buyer_user_id', DB::table('review_reminder_stops')->select('user_id'))
            ->whereNotIn('id', DB::table('shop_reviews')->select('seller_order_id'))
            ->whereNotIn('id', DB::table('order_returns')->select('seller_order_id'))
            ->whereNotIn('id', DB::table('complaints')->whereNotNull('seller_order_id')->select('seller_order_id'))
            ->with(['shopOrder', 'lines'])->chunkById(200, function ($orders) use (&$sent) {
                foreach ($orders as $order) {
                    if (self::whyNot($order) === null && $order->takenLines()->isNotEmpty()) {
                        $sent += ReviewNotices::remind($order);
                    }
                }
            });

        return $sent;
    }

    // ---------------------------------------------------------------- inside

    private static function page($query, ?int $stars, ?int $perPage): LengthAwarePaginator
    {
        return $query->when($stars !== null, fn ($q) => $q->where('stars', $stars)->whereNull('hidden_at'))->with(['photos', 'line'])
            ->orderByDesc('written_at')->orderByDesc('id')->paginate($perPage ?? (int) ReviewSettings::get('per_page'))->withQueryString();
    }

    /** The first name alone: "মোঃ করিম মিয়া" is "করিম". */
    public static function firstName(string $name): string
    {
        $words = preg_split('/[\s.:,]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $titles = ['মো', 'মোঃ', 'মোহাম্মদ', 'মোহাম্মাদ', 'মুহাম্মদ', 'মোছা', 'মোছাঃ', 'মোসা', 'মোসাঃ', 'জনাব', 'ডা', 'ডাঃ', 'md', 'mohammad', 'mohammed', 'muhammad', 'mst', 'mr', 'mrs', 'ms', 'dr'];
        $first = collect($words)->first(fn (string $w) => ! in_array(mb_strtolower($w), $titles, true)) ?? '';

        // Somebody who wrote a number for a name keeps it to themselves.
        return preg_match('/\p{Nd}/u', $first) ? '' : mb_substr($first, 0, 60);
    }

    /** The buyer belongs to the shop: by their account, or by the mobile the order was made with. */
    private static function isOwnShop(SellerOrder $order): bool
    {
        $order->loadMissing('business.owner');
        $owner = $order->business?->owner;

        return ($owner !== null && ((string) $owner->getKey() === (string) $order->buyer_user_id || $owner->mobile === $order->buyer_mobile))
            || Membership::query()->withoutGlobalScope('business')->where('business_id', $order->business_id)->where('status', Membership::ACTIVE)
                ->where(fn ($q) => $q->where('mobile', $order->buyer_mobile)->when($order->buyer_user_id !== null, fn ($w) => $w->orWhere('user_id', $order->buyer_user_id)))->exists();
    }

    /** An admin does not decide about a shop they belong to. */
    private static function notOwn(ShopReview $row, string $adminId): void
    {
        if ((string) $row->business?->owner_id === $adminId || Membership::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('user_id', $adminId)->where('status', Membership::ACTIVE)->exists()) {
            throw new ReviewException('own_business', [], 'note');
        }
    }

    private static function move(ShopReview $review, Closure $do): ShopReview
    {
        return DB::transaction(function () use ($review, $do) {
            RatingSums::lock((string) $review->business_id);
            $row = ShopReview::query()->whereKey($review->getKey())->lockForUpdate()->firstOrFail();
            $do($row);

            return $row->refresh();
        });
    }

    /** @param array<string, mixed> $meta */
    private static function audit(ShopReview $row, string $what, array $meta = []): void
    {
        Audit::record('commerce.shop_review.'.$what, $row, summary: __('shop_review.audit.'.$what, ['product' => $row->line?->title(), 'order' => $row->order?->number], 'bn'), meta: $meta, business: (string) $row->business_id);
    }
}
