<?php

namespace App\Modules\ShopChats\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\ShopChats\Models\ShopChat;
use Illuminate\Support\Str;

/**
 * M20.04 What a talk is about: a product on sale, a buyer's own order or
 * the shop itself. A page gives it in three query words: listing (slug),
 * order (the seller's order number) or shop (the store page's slug).
 * Added by hand (batch 17).
 */
final readonly class ChatSubject
{
    private function __construct(public string $kind, public Business $business, public string $title, public ?string $id, public string $key) {}

    /** What the buyer asks about, or null: not there, not on sale, or not their order. @param array<string, mixed> $query */
    public static function forBuyer(array $query, User $user): ?self
    {
        $text = fn (string $key) => is_string($query[$key] ?? null) && $query[$key] !== '' ? (string) $query[$key] : null;

        if (($slug = $text('listing')) !== null) {
            return ($listing = PublicListings::find($slug)) === null ? null : self::listing($listing);
        }

        if (($number = $text('order')) !== null) {
            $order = SellerOrder::query()->withoutGlobalScope('business')->where('number', $number)->where('buyer_user_id', $user->getKey())
                // One not paid online yet is not the seller's to see (M18.03).
                ->where(fn ($q) => $q->where('payment_method', 'cod')->orWhereNotNull('paid_at'))->with('business')->first();

            return $order === null ? null : self::order($order);
        }

        if (($slug = $text('shop')) !== null && ($store = SellerStores::visible($slug)) !== null) {
            return new self(ShopChat::SHOP, $store->business, Str::limit((string) $store->name, 190, ''), null, $slug);
        }

        return null;
    }

    public static function listing(OnlineListing $listing): self
    {
        return new self(ShopChat::LISTING, $listing->business, Str::limit((string) $listing->name, 190, ''), (string) $listing->getKey(), (string) $listing->slug);
    }

    public static function order(SellerOrder $order): self
    {
        return new self(ShopChat::ORDER, $order->business, (string) $order->number, (string) $order->getKey(), (string) $order->number);
    }

    /** The query of the page and of its form. @return array<string, string> */
    public function query(): array
    {
        return [$this->kind => $this->key];
    }

    /** The talk of this buyer about it, when there is one. */
    public function of(string $userId): ?ShopChat
    {
        return ShopChat::query()->where('user_id', $userId)->where('kind', $this->kind)->where('business_id', $this->business->getKey())
            ->when($this->kind === ShopChat::LISTING, fn ($q) => $q->where('online_listing_id', $this->id))
            ->when($this->kind === ShopChat::ORDER, fn ($q) => $q->where('seller_order_id', $this->id))->first();
    }

    /** @return array<string, mixed> the columns that say what a talk is about */
    public function columns(): array
    {
        return [
            'kind' => $this->kind, 'subject' => $this->title,
            'online_listing_id' => $this->kind === ShopChat::LISTING ? $this->id : null,
            'seller_order_id' => $this->kind === ShopChat::ORDER ? $this->id : null,
        ];
    }
}
