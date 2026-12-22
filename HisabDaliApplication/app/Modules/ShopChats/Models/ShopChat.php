<?php

namespace App\Modules\ShopChats\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M20.04 One talk of a buyer with a shop; made and moved only by ShopChats.
 * It has no business scope because buyers have no business open: the
 * seller's pages ask with ofSeller(). Added by hand (batch 17).
 */
class ShopChat extends Model
{
    use HasUuids;

    public const BUYER = 'buyer';

    public const SELLER = 'seller';

    public const LISTING = 'listing';

    public const ORDER = 'order';

    public const SHOP = 'shop';

    protected $table = 'shop_chats';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['last_no' => 'integer', 'buyer_unread' => 'integer', 'seller_unread' => 'integer', 'last_at' => 'datetime', 'delete_after' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(OnlineListing::class, 'online_listing_id')->withoutGlobalScope('business');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ShopChatMessage::class)->orderBy('message_no');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ShopChatReport::class)->orderByDesc('created_at');
    }

    public function scopeOfSeller(Builder $query, Business $business): Builder
    {
        return $query->where('shop_chats.business_id', $business->getKey());
    }

    public function scopeOfBuyer(Builder $query, User $user): Builder
    {
        return $query->where('shop_chats.user_id', $user->getKey());
    }

    /** By what it is about or the buyer's name. */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(shop_chats.subject) like ?', [$like])
            ->orWhereHas('buyer', fn (Builder $u) => $u->whereRaw('lower(name) like ?', [$like])));
    }

    public function unreadOf(string $side): int
    {
        return $side === self::BUYER ? $this->buyer_unread : $this->seller_unread;
    }

    public function auditType(): string
    {
        return 'shop_chat';
    }

    public function auditLabel(): string
    {
        return (string) $this->subject;
    }
}
