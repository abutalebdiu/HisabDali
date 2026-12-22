<?php

namespace App\Modules\BigListings\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use App\Support\Display;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M15.14 A time to come and see a vehicle or machine; made and moved only by
 * Viewings. No business scope, because the buyer opens it with no business
 * open: the seller's pages ask with ofSeller(). Added by hand (batch 17).
 */
class ListingViewing extends Model
{
    use HasUuids;

    public const ASKED = 'asked';

    public const OFFERED = 'offered';

    public const AGREED = 'agreed';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const CALLED_OFF = 'called_off';

    public const NO_ANSWER = 'no_answer';

    public const DONE = 'done';

    public const MISSED = 'missed';

    public const OPEN = [self::ASKED, self::OFFERED, self::AGREED];

    public const STATES = [...self::OPEN, self::DONE, self::MISSED, self::REFUSED, self::WITHDRAWN, self::CALLED_OFF, self::NO_ANSWER];

    protected $table = 'listing_viewings';

    protected $guarded = ['*'];

    protected $hidden = ['view_key'];

    protected $attributes = ['state' => self::ASKED];

    protected function casts(): array
    {
        return ['wanted_at' => 'datetime', 'offered_at' => 'datetime', 'meets_at' => 'datetime', 'answered_at' => 'datetime', 'reminded_at' => 'datetime', 'over_at' => 'datetime'];
    }

    public function scopeOfSeller(Builder $query, Business $business): Builder
    {
        return $query->where('listing_viewings.business_id', $business->getKey());
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(OnlineListing::class, 'online_listing_id')->withoutGlobalScope('business');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    /** The time that counts now: agreed, else offered, else asked for. */
    public function at(): CarbonInterface
    {
        return $this->meets_at ?? ($this->state === self::OFFERED ? $this->offered_at : $this->wanted_at);
    }

    /** "শুক্রবার, ২৫-১২-২০২৬, ১৫:৩০" in Dhaka time, in the page language. */
    public static function timeText(CarbonInterface $at): string
    {
        $local = $at->copy()->timezone('Asia/Dhaka');

        return __('seller_store.days.'.strtolower($local->format('D'))).', '.Display::digits($local->format('d-m-Y, H:i'));
    }

    public function stateLabel(): string
    {
        return (string) __('listing_viewings.state.'.$this->state);
    }

    public function auditType(): string
    {
        return 'listing_viewing';
    }

    public function auditLabel(): string
    {
        return (string) $this->listing()->value('name');
    }
}
