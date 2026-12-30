<?php

namespace App\Modules\PriceOffers\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Models\PriceOfferLine;
use App\Modules\PriceOffers\Models\PriceOfferStep;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Support\ChatBlocks;
use App\Modules\ShopChats\Support\ChatException;
use App\Modules\ShopChats\Support\ChatText;
use App\Modules\ShopChats\Support\ShopChats;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Site\ShopCatalog;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M16.05 Bargaining and bulk quotes: the only writer of price_offers.
 *
 *  - ask(): a buyer names a price for one row the seller lets them talk
 *    about; askQuote(): several goods of a shop at once, or things in words;
 *  - the seller takes it, answers with other figures or refuses; the buyer
 *    takes the answer (all of it or some lines), names another price while
 *    rounds are left, or withdraws; each step gives the other side
 *    offer_hours;
 *  - what both agreed on is a right of that buyer for that row, quantity and
 *    time (Deals): it goes into the bag, the checkout looks at it again
 *    under a lock, and it is used once. No goods are kept for it, and the
 *    delivery charge is the usual one.
 *
 * Nobody names a price at or above the shop's own; the seller's lowest
 * price only decides whether an offer is taken by itself, and an offer
 * under it always goes to the seller, so it cannot be found out from the
 * answer. Quantities are thousandths of the row's unit, money whole paisa.
 * Added by hand (batch 17).
 */
final class PriceOffers
{
    /** Why this person cannot make an offer to this shop, or null. */
    public static function whyNot(Business $business, User $user): ?PriceOfferException
    {
        $chat = ChatBlocks::why((string) $business->getKey(), (string) $user->getKey(), ShopChat::BUYER);

        return match (true) {
            ! PriceOfferSettings::enabled() => new PriceOfferException('off'),
            $business->status === 'closed' => new PriceOfferException('shop_closed'),
            ShopChats::isOwn($business, $user) => new PriceOfferException('own'),
            $chat !== null => PriceOfferException::from(new ChatException($chat), 'offer'),
            default => null,
        };
    }

    /** @param array{district?: ?string, upazila?: ?string} $place @throws PriceOfferException */
    public static function ask(User $user, OnlineListing $listing, string $variantId, int $qty, int $rate, ?string $note, array $place): PriceOffer
    {
        $business = $listing->business;
        self::mayAsk($business, $user);
        $talk = $listing->isBig() ? null : PriceTalks::on($variantId);
        $variant = $listing->variants->firstWhere('id', $variantId);

        if ($talk === null || $variant === null) {
            throw new PriceOfferException('not_talked', field: 'variant');
        }

        if ($qty < Num::parse((string) $talk->min_qty, Num::QTY)) {
            throw new PriceOfferException('qty_less', ['qty' => $variant->qtyText($talk->min_qty)], 'qty');
        }

        self::reaches($listing, $place['district'] ?? null);
        $line = self::line($business, $listing, $variant, $qty, $rate, PriceOffer::BUYER, ['qty' => 'qty', 'rate' => 'rate']);

        return self::make($business, $user, PriceOffer::TALK, $place, [$line], self::words($note), $variantId, $talk->auto_accept && $rate >= (int) $talk->lowest_paisa);
    }

    /**
     * Several goods at once. A line is {variant_id, qty, rate (or null)} or
     * {words} for something that is not in the shop's list.
     *
     * @param  list<array{variant_id?: string, qty?: int, rate?: ?int, words?: string}>  $lines
     * @param  array{district?: ?string, upazila?: ?string}  $place
     *
     * @throws PriceOfferException
     */
    public static function askQuote(User $user, Business $business, array $lines, ?string $note, array $place): PriceOffer
    {
        self::mayAsk($business, $user);

        if (! PriceOfferSettings::takesQuotes($business)) {
            throw new PriceOfferException('no_quotes');
        }

        if ($lines === []) {
            throw new PriceOfferException('no_lines', field: 'lines');
        }

        $rows = [];
        $seen = [];

        foreach ($lines as $i => $data) {
            if (isset($data['words'])) {
                $words = (string) self::words($data['words']);
                $rows[] = ['name' => Str::limit($words, 190, ''), 'words' => Str::limit($words, 290, '')];

                continue;
            }

            [$listing, $variant] = self::row($business, (string) $data['variant_id'], 'lines.'.$i.'.variant_id');

            if (isset($seen[(string) $variant->id])) {
                throw new PriceOfferException('twice', ['item' => self::nameOf($listing, $variant)], 'lines.'.$i.'.variant_id');
            }

            $seen[(string) $variant->id] = true;
            self::reaches($listing, $place['district'] ?? null, 'lines.'.$i.'.variant_id');
            $rows[] = self::line($business, $listing, $variant, (int) $data['qty'], $data['rate'] ?? null, PriceOffer::BUYER, ['qty' => 'lines.'.$i.'.qty', 'rate' => 'lines.'.$i.'.rate']);
        }

        return self::make($business, $user, PriceOffer::QUOTE, $place, $rows, self::words($note), null, false);
    }

    /**
     * The seller's own figures. A line that is left out cannot be given.
     *
     * @param  array<string, array{qty: int, rate: int, variant_id?: ?string}>  $figures  by line id; variant_id for a line in words
     * @param  Closure(PriceOffer): void|null  $also  run in the same step (OfferQuotation)
     *
     * @throws PriceOfferException
     */
    public static function answer(Business $business, PriceOffer $offer, array $figures, ?string $note, ?string $userId, ?Closure $also = null): PriceOffer
    {
        return self::move($offer, PriceOffer::SELLER, function (PriceOffer $row) use ($business, $figures, $note, $userId, $also) {
            $given = 0;

            foreach ($row->lines as $line) {
                $id = (string) $line->getKey();

                if (! isset($figures[$id])) {
                    $line->forceFill(['can_give' => false])->save();

                    continue;
                }

                $field = 'lines.'.$id;
                [$listing, $variant] = self::row($business, (string) ($line->online_listing_variant_id ?? $figures[$id]['variant_id'] ?? ''), $field.'.variant_id');
                $line->forceFill(['can_give' => true] + self::line($business, $listing, $variant, $figures[$id]['qty'], $figures[$id]['rate'], PriceOffer::SELLER, ['qty' => $field.'.qty', 'rate' => $field.'.rate']))->save();
                $given++;
            }

            if ($given === 0) {
                throw new PriceOfferException('nothing_given', field: 'lines');
            }

            self::waitOn($row, PriceOffer::BUYER);
            self::say($row, PriceOffer::SELLER, 'answered', self::words($note), $userId);

            if ($also !== null) {
                $also($row->load('lines'));
            }

            self::audit($row, 'answered', business: $business);
            DB::afterCommit(fn () => PriceOfferNotices::buyer($row, 'answered'));
        });
    }

    /** The seller takes the buyer's own figures. */
    public static function take(Business $business, PriceOffer $offer, ?string $userId): PriceOffer
    {
        return self::move($offer, PriceOffer::SELLER, function (PriceOffer $row) use ($business, $userId) {
            $lines = $row->lines->where('can_give', true);

            if ($lines->contains(fn (PriceOfferLine $l) => $l->rate_paisa === null || $l->online_listing_variant_id === null)) {
                throw new PriceOfferException('needs_prices');
            }

            self::agree($row, $lines->pluck('id')->all(), PriceOffer::SELLER, $userId);
            OfferQuotation::over($row, 'new_prices');
            self::audit($row, 'accepted', business: $business);
            DB::afterCommit(fn () => PriceOfferNotices::buyer($row, 'accepted'));
        });
    }

    /** The buyer takes the seller's figures for these lines; the others fall away. @param list<string> $lineIds */
    public static function accept(PriceOffer $offer, array $lineIds, ?string $userId): PriceOffer
    {
        return self::move($offer, PriceOffer::BUYER, function (PriceOffer $row) use ($lineIds, $userId) {
            $can = $row->lines->filter(fn (PriceOfferLine $l) => $l->can_give && in_array((string) $l->getKey(), $lineIds, true));

            if ($can->isEmpty()) {
                throw new PriceOfferException('pick_lines', field: 'pick');
            }

            self::agree($row, $can->pluck('id')->all(), PriceOffer::BUYER, $userId);
            OfferQuotation::agreed($row, $can->count() === $row->lines->where('can_give', true)->count());
            self::audit($row, 'accepted');
            DB::afterCommit(fn () => PriceOfferNotices::seller($row, 'accepted'));
        });
    }

    /**
     * The buyer names other prices.
     *
     * @param  array<string, array{qty: int, rate: int}>  $figures  by line id
     */
    public static function counter(PriceOffer $offer, array $figures, ?string $note, ?string $userId): PriceOffer
    {
        return self::move($offer, PriceOffer::BUYER, function (PriceOffer $row) use ($figures, $note, $userId) {
            if ($row->rounds >= ($max = (int) PriceOfferSettings::get('max_rounds'))) {
                throw new PriceOfferException('no_rounds', ['max' => Display::number($max)]);
            }

            $business = $row->business()->firstOrFail();
            $lines = $row->lines->where('can_give', true);

            foreach ($lines as $line) {
                $id = (string) $line->getKey();
                $new = $figures[$id] ?? throw new PriceOfferException('needs_prices', field: 'lines.'.$id.'.rate');
                [$listing, $variant] = self::row($business, (string) $line->online_listing_variant_id, 'lines.'.$id.'.qty');

                if ($new['qty'] === $line->milli() && $new['rate'] > (int) $line->rate_paisa) {
                    throw new PriceOfferException('over_answer', ['price' => Money::show((int) $line->rate_paisa)], 'lines.'.$id.'.rate');
                }

                $line->forceFill(self::line($business, $listing, $variant, $new['qty'], $new['rate'], PriceOffer::BUYER, ['qty' => 'lines.'.$id.'.qty', 'rate' => 'lines.'.$id.'.rate']))->save();
            }

            $row->rounds++;
            self::waitOn($row, PriceOffer::SELLER);
            self::say($row, PriceOffer::BUYER, 'countered', self::words($note), $userId);
            $talk = $row->kind === PriceOffer::TALK && $row->online_listing_variant_id !== null ? PriceTalks::on((string) $row->online_listing_variant_id) : null;
            $line = $lines->first();

            if ($talk?->auto_accept && $line->rate_paisa >= (int) $talk->lowest_paisa && $line->milli() >= Num::parse((string) $talk->min_qty, Num::QTY)) {
                self::agree($row, [(string) $line->getKey()], PriceOffer::SYSTEM, null);
                OfferQuotation::over($row, 'new_prices');
                self::audit($row, 'accepted');
                DB::afterCommit(fn () => [PriceOfferNotices::seller($row, 'auto'), PriceOfferNotices::buyer($row, 'accepted')]);

                return;
            }

            self::audit($row, 'countered');
            DB::afterCommit(fn () => PriceOfferNotices::seller($row, 'countered'));
        });
    }

    /** The seller says no, with words. */
    public static function refuse(Business $business, PriceOffer $offer, string $note, ?string $userId): PriceOffer
    {
        return self::move($offer, PriceOffer::SELLER, function (PriceOffer $row) use ($business, $note, $userId) {
            self::close($row, PriceOffer::REFUSED, PriceOffer::SELLER);
            self::say($row, PriceOffer::SELLER, 'refused', self::words($note), $userId);
            OfferQuotation::over($row, 'refused');
            self::audit($row, 'refused', business: $business);
            DB::afterCommit(fn () => PriceOfferNotices::buyer($row, 'refused'));
        });
    }

    /** The buyer does not want it any more, whoever's turn it is. */
    public static function withdraw(PriceOffer $offer, ?string $userId): PriceOffer
    {
        return self::move($offer, null, function (PriceOffer $row) use ($userId) {
            self::close($row, PriceOffer::WITHDRAWN, PriceOffer::BUYER);
            self::say($row, PriceOffer::BUYER, 'withdrew', null, $userId);
            OfferQuotation::over($row, 'withdrawn');
            self::audit($row, 'withdrawn');
        });
    }

    /** The job: nobody answered in time, or an agreed price was not used. One that fails never stops the others. */
    public static function run(): int
    {
        $done = 0;

        foreach (PriceOffer::query()->whereIn('state', [PriceOffer::OPEN, PriceOffer::AGREED])->where('valid_until', '<=', now())->orderBy('valid_until')->limit((int) PriceOfferSettings::get('batch'))->pluck('id') as $id) {
            try {
                $done += DB::transaction(function () use ($id) {
                    $row = PriceOffer::query()->whereKey($id)->lockForUpdate()->firstOrFail();

                    if (! in_array($row->state, [PriceOffer::OPEN, PriceOffer::AGREED], true) || $row->valid_until->isFuture()) {
                        return 0;
                    }

                    $silent = $row->waits_on === PriceOffer::SELLER;
                    // Some lines ordered and the rest let go is still an order.
                    self::close($row, $row->lines()->whereNotNull('used_at')->exists() ? PriceOffer::DONE : PriceOffer::EXPIRED, PriceOffer::SYSTEM);
                    self::say($row, PriceOffer::SYSTEM, 'expired', null, null);
                    OfferQuotation::over($row, 'expired');
                    self::audit($row, 'expired');

                    if ($silent) {
                        DB::afterCommit(fn () => PriceOfferNotices::buyer($row, 'no_answer'));
                    }

                    return 1;
                });
            } catch (Throwable $e) {
                Log::warning('price_offers.job failed', ['offer' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /**
     * Agreed lines were ordered (M17.02).
     *
     * @internal only Deals::used(), inside the checkout's transaction and with the offer's row locked
     *
     * @param  list<string>  $lineIds
     */
    public static function ordered(PriceOffer $row, array $lineIds, SellerOrder $order): void
    {
        PriceOfferLine::query()->where('price_offer_id', $row->getKey())->whereKey($lineIds)->update(['used_at' => now(), 'seller_order_id' => $order->getKey(), 'updated_at' => now()]);
        $row->load('lines');

        if (! $row->lines->contains(fn (PriceOfferLine $l) => $l->agreed && $l->used_at === null)) {
            self::close($row, PriceOffer::DONE, PriceOffer::BUYER);
        }

        self::say($row, PriceOffer::BUYER, 'ordered', (string) $order->number, $order->buyer_user_id === null ? null : (string) $order->buyer_user_id);
        OfferQuotation::ordered($row, $order);
        self::audit($row, 'ordered', ['order' => (string) $order->number]);
    }

    /**
     * The order the agreed lines went into was called off: they can be
     * ordered again, once (batch 51).
     *
     * @internal only Deals::follow(), with the offer's row locked
     */
    public static function cameBack(PriceOffer $row, SellerOrder $order): void
    {
        $count = PriceOfferLine::query()->where('price_offer_id', $row->getKey())->where('seller_order_id', $order->getKey())->whereNotNull('used_at')->whereNull('back_at')
            ->update(['used_at' => null, 'back_at' => now(), 'updated_at' => now()]);

        if ($count === 0) {
            return;
        }

        $row->forceFill(['state' => PriceOffer::AGREED, 'waits_on' => null, 'closed_at' => null, 'closed_by' => null])->save();
        self::say($row, PriceOffer::SYSTEM, 'came_back', (string) $order->number, null);
        self::audit($row, 'came_back', ['order' => (string) $order->number]);
    }

    /** The name a buyer and a seller read. */
    public static function nameOf(OnlineListing $listing, OnlineListingVariant $variant): string
    {
        return Str::limit($listing->name.(filled($variant->label) ? ' ('.$variant->label.')' : ''), 190, '');
    }

    // -------------------------------------------------------------- inside

    private static function mayAsk(Business $business, User $user): void
    {
        if (($why = self::whyNot($business, $user)) !== null) {
            throw $why;
        }
    }

    /** @param array<string, ?string> $place @param list<array<string, mixed>> $lines */
    private static function make(Business $business, User $user, string $kind, array $place, array $lines, ?string $note, ?string $variantId, bool $auto): PriceOffer
    {
        try {
            return DB::transaction(function () use ($business, $user, $kind, $place, $lines, $note, $variantId, $auto) {
                self::notTooMany((string) $user->getKey());
                $row = new PriceOffer;
                $row->forceFill([
                    'number' => self::nextNumber(), 'business_id' => $business->getKey(), 'user_id' => $user->getKey(), 'person_name' => mb_substr((string) $user->name, 0, 100),
                    'district' => ($place['district'] ?? null) ?: null, 'upazila' => ($place['upazila'] ?? null) ?: null, 'kind' => $kind, 'online_listing_variant_id' => $variantId,
                    'state' => PriceOffer::OPEN, 'waits_on' => PriceOffer::SELLER, 'rounds' => 1, 'opened_at' => now(), 'valid_until' => self::until('offer_hours'),
                ])->save();

                foreach ($lines as $i => $line) {
                    (new PriceOfferLine)->forceFill($line + ['price_offer_id' => $row->getKey(), 'business_id' => $business->getKey(), 'line_no' => $i + 1])->save();
                }

                $row->load('lines');
                self::say($row, PriceOffer::BUYER, 'asked', $note, (string) $user->getKey());
                self::audit($row, 'asked');

                if ($auto) {
                    self::agree($row, $row->lines->pluck('id')->all(), PriceOffer::SYSTEM, null);
                    self::audit($row, 'accepted');
                }

                DB::afterCommit(fn () => PriceOfferNotices::seller($row, $auto ? 'auto' : ($kind === PriceOffer::QUOTE ? 'asked_quote' : 'asked')));

                return $row->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new PriceOfferException($kind === PriceOffer::QUOTE ? 'quote_open' : 'talk_open');
        }
    }

    /** One buyer cannot flood sellers. */
    private static function notTooMany(string $userId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['price_offers.user.'.$userId]);
        $mine = fn () => PriceOffer::query()->where('user_id', $userId);

        if ($mine()->where('state', PriceOffer::OPEN)->count() >= ($max = (int) PriceOfferSettings::get('max_open'))) {
            throw new PriceOfferException('too_many_open', ['max' => Display::number($max)]);
        }

        if ($mine()->where('opened_at', '>', now()->subDay())->count() >= ($max = (int) PriceOfferSettings::get('per_day'))) {
            throw new PriceOfferException('too_many_day', ['max' => Display::number($max)]);
        }
    }

    /** A row of this shop that is on sale. @return array{0: OnlineListing, 1: OnlineListingVariant} */
    private static function row(Business $business, string $variantId, string $field): array
    {
        $slug = ! Str::isUuid($variantId) ? null : OnlineListing::query()->withoutGlobalScope('business')->where('online_listings.business_id', $business->getKey())
            ->join('online_listing_variants as v', 'v.online_listing_id', '=', 'online_listings.id')->where('v.id', $variantId)->value('online_listings.slug');
        $listing = $slug === null ? null : PublicListings::find($slug);
        $variant = $listing === null || $listing->isBig() ? null : $listing->variants->firstWhere('id', $variantId);

        return $variant === null ? throw new PriceOfferException('not_on_sale', field: $field) : [$listing, $variant];
    }

    /**
     * The columns of a line after its figures were checked against the shop's
     * own price and quantity rules now. A buyer's price may be left open.
     *
     * @param  array{qty: string, rate: string}  $fields  the form's names, for the message
     * @return array<string, mixed>
     */
    private static function line(Business $business, OnlineListing $listing, OnlineListingVariant $variant, int $qty, ?int $rate, string $side, array $fields): array
    {
        $quote = ListingPrices::quote($business, $variant, $qty);

        if ($quote['error'] !== null) {
            throw new PriceOfferException($quote['error'] === 'price' ? 'not_on_sale' : 'qty_'.$quote['error'], $quote['values'], $fields['qty']);
        }

        if ($rate !== null && ($rate < 1 || Num::mulDiv($rate, $qty, 1000) < 1)) {
            throw new PriceOfferException('rate_low', field: $fields['rate']);
        }

        if ($rate !== null && ($side === PriceOffer::BUYER ? $rate >= $quote['rate_paisa'] : $rate > $quote['rate_paisa'])) {
            throw new PriceOfferException($side === PriceOffer::BUYER ? 'rate_not_lower' : 'rate_higher', ['price' => Money::show($quote['rate_paisa'])], $fields['rate']);
        }

        return [
            'online_listing_variant_id' => (string) $variant->id, 'name' => self::nameOf($listing, $variant), 'unit_label' => (string) $variant->unit?->name_bn,
            'qty' => Num::format($qty, 3), 'rate_paisa' => $rate, 'shop_rate_paisa' => $quote['rate_paisa'],
        ];
    }

    private static function reaches(OnlineListing $listing, ?string $district, string $field = 'district'): void
    {
        if (! ShopCatalog::canReach(ShopCatalog::product($listing), $district)) {
            throw new PriceOfferException('not_your_area', ['item' => $listing->title()], $field);
        }
    }

    /** The chat's rules for words count here too. */
    private static function words(?string $text): ?string
    {
        if (blank($text)) {
            return null;
        }

        try {
            return ChatText::clean((string) $text, false)[0];
        } catch (ChatException $e) {
            throw PriceOfferException::from($e, 'note');
        }
    }

    /** Under the offer's lock, only while it is open and it is this side's turn (null = whoever's). */
    private static function move(PriceOffer $offer, ?string $side, Closure $do): PriceOffer
    {
        return DB::transaction(function () use ($offer, $side, $do) {
            $row = PriceOffer::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->isOpen() || $row->valid_until->isPast()) {
                throw new PriceOfferException('closed', ['number' => $row->number]);
            }

            if ($side !== null && $row->waits_on !== $side) {
                throw new PriceOfferException('not_your_turn');
            }

            $row->load('lines');
            $do($row);

            return $row->refresh();
        });
    }

    /** @param list<string> $lineIds */
    private static function agree(PriceOffer $row, array $lineIds, string $side, ?string $userId): void
    {
        $row->lines()->whereKey($lineIds)->update(['agreed' => true, 'updated_at' => now()]);
        $row->forceFill(['state' => PriceOffer::AGREED, 'waits_on' => null, 'agreed_at' => now(), 'valid_until' => self::until('buy_hours')])->save();
        $row->load('lines');
        self::say($row, $side, 'accepted', null, $userId);
    }

    private static function waitOn(PriceOffer $row, string $who): void
    {
        $row->forceFill(['waits_on' => $who, 'valid_until' => self::until('offer_hours')])->save();
    }

    private static function close(PriceOffer $row, string $state, string $by): void
    {
        $row->forceFill(['state' => $state, 'waits_on' => null, 'closed_at' => now(), 'closed_by' => $by])->save();
    }

    private static function until(string $hours): Carbon
    {
        return now()->addHours((int) PriceOfferSettings::get($hours));
    }

    private static function say(PriceOffer $row, string $side, string $action, ?string $note, ?string $userId): void
    {
        $figures = in_array($action, ['asked', 'answered', 'countered', 'accepted'], true) ? $row->lines()->get()
            ->filter(fn (PriceOfferLine $l) => $action === 'accepted' ? $l->agreed : $l->can_give)
            ->map(fn (PriceOfferLine $l) => ['line_no' => $l->line_no, 'qty' => $l->qty, 'rate_paisa' => $l->rate_paisa])->values()->all() : null;

        (new PriceOfferStep)->forceFill([
            'price_offer_id' => $row->getKey(), 'step_no' => (int) PriceOfferStep::query()->where('price_offer_id', $row->getKey())->max('step_no') + 1,
            'side' => $side, 'action' => $action, 'figures' => $figures, 'note' => $note, 'user_id' => $userId, 'created_at' => now(),
        ])->save();
    }

    /** @param array<string, mixed> $meta */
    private static function audit(PriceOffer $row, string $action, array $meta = [], ?Business $business = null): void
    {
        Audit::record('commerce.price_offer.'.$action, $row, summary: __('price_offer.audit.'.$action, ['number' => $row->number], 'bn'),
            meta: $meta + ['kind' => $row->kind], business: $business ?? (string) $row->business_id);
    }

    /** OF-26-000001. */
    private static function nextNumber(): string
    {
        $stem = PriceOfferSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('price_offers.number'))");
        $last = DB::table('price_offers')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) PriceOfferSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
