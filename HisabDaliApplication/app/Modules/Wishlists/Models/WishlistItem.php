<?php

namespace App\Modules\Wishlists\Models;

use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M16.04 One saved product of a person with an account; written only by Wishlist and WishlistNews. Added by hand (batch 17). */
class WishlistItem extends Model
{
    use HasUuids;

    protected $table = 'wishlist_items';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'told_paisa' => 'integer', 'told_at' => 'datetime', 'was_out' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(OnlineListing::class, 'online_listing_id')->withoutGlobalScope('business');
    }
}
