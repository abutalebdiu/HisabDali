<?php

namespace App\Modules\TravelPackages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Ledger\Support\Money;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M44.01 One price of a group: a kind of room and an age. A row that is not
 * offered any more stays with active false, because bookings point to it; a
 * booking keeps the price it was made with. Written only by Support\Groups.
 * Added by hand (batch 27).
 */
class TravelPrice extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FOR = ['adult', 'child', 'infant'];

    protected $table = 'travel_prices';

    protected $guarded = ['*'];

    protected $attributes = ['for_whom' => 'adult', 'takes_seat' => true, 'active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['takes_seat' => 'boolean', 'active' => 'boolean', 'price_paisa' => 'integer', 'sort' => 'integer'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TravelGroup::class, 'group_id')->withoutGlobalScope('business');
    }

    public function forWhomLabel(?string $locale = null): string
    {
        return (string) __('travel_packages.for_whom.'.$this->for_whom, [], $locale);
    }

    /** "৪ জনের রুম, বড়" or "শিশু (আসন ছাড়া)". */
    public function label(?string $locale = null): string
    {
        $text = ($this->name ? $this->name.', ' : '').$this->forWhomLabel($locale);

        return $this->takes_seat ? $text : $text.' '.__('travel_packages.no_seat', [], $locale);
    }

    public function priceText(): string
    {
        return Money::show((int) $this->price_paisa);
    }
}
