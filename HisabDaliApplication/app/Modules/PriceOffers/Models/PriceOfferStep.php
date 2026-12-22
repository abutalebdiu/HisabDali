<?php

namespace App\Modules\PriceOffers\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M16.05 One step of a price offer with the figures of that moment; only added, by PriceOffers. Added by hand (batch 17). */
class PriceOfferStep extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'price_offer_steps';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['step_no' => 'integer', 'figures' => 'array'];
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
