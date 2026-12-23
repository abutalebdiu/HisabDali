<?php

namespace App\Modules\ServiceProviders\Support;

use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use Carbon\CarbonImmutable;

/**
 * M81.05 One provider in the list a buyer picks from, with its own price for
 * what was asked. offer->item is loaded. Money in paisa. No mobile and no
 * address: a buyer gets the number after the provider confirmed. Added by
 * hand (batch 22).
 */
final readonly class ProviderCard
{
    /**
     * @param  int|null  $unit  price of one (or of an hour); null where a price comes after a look
     * @param  int|null  $visit  charge for coming and looking, only for such services
     * @param  int|null  $estimate  unit x quantity, or the visit charge
     * @param  bool  $verified  HisabDali has checked who its owner is (M80.13) and its skill in this kind of service (M81.10)
     * @param  int  $near  0 it starts from the same upazila, 1 the same district, 2 further away; there is no GPS of the buyer
     * @param  array{day: string, slot: string}|null  $next  the first free time
     * @param  bool  $from  no option was picked: the price is the lowest of its options
     * @param  CarbonImmutable|null  $policeOn  the date on the police clearance HisabDali saw
     */
    public function __construct(
        public Provider $provider,
        public ServiceOffer $offer,
        public ?int $unit,
        public ?int $visit,
        public ?int $estimate,
        public bool $verified,
        public int $near,
        public ?array $next,
        public bool $from = false,
        public ?ServiceOption $option = null,
        public int $quantity = 1,
        public ?string $day = null,
        public ?string $slot = null,
        public ?CarbonImmutable $policeOn = null,
    ) {}

    /** The booking form with this provider and what was picked so far. */
    public function bookUrl(): string
    {
        return route('services.book', array_filter(['slug' => $this->offer->item->slug, 'provider' => $this->provider->slug, 'option' => $this->option?->getKey(), 'quantity' => $this->quantity > 1 ? $this->quantity : null, 'day' => $this->day, 'slot' => $this->slot]));
    }
}
