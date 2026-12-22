{{-- M15.14 The facts of a vehicle or machine, for its seller and the admin. The registration number is shown covered, to them too. Needs $big. Added by hand (batch 17). --}}
@php
    use App\Modules\BigListings\Models\BigListing;
    use App\Modules\BigListings\Support\ViewingTimes;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $rows = array_filter([
        'big_kind_id' => $big->bigKind?->label(),
        'big_brand_id' => $big->brandName(),
        'model' => $big->model,
        'made_year' => $big->made_year === null ? null : Display::digits((string) $big->made_year),
        'km' => $big->km === null ? null : Display::number(number_format($big->km)),
        'fuel' => $big->fuelLabel(),
        'gear' => $big->pickLabel('gear'),
        'cc' => $big->cc === null ? null : __('big_listings.site.cc', ['cc' => Display::number($big->cc)]),
        'past' => $big->pickLabel('past'),
        'condition' => $big->conditionLabel(),
        'registration' => $big->paperText('registration'),
        'fitness' => $big->paperText('fitness'),
        'tax_token' => $big->paperText('tax_token'),
        'price' => $big->price_kind === BigListing::ASK ? __('big_listings.options.price_kind.ask') : ($big->price_paisa === null ? null : Money::show($big->price_paisa).($big->price_kind === BigListing::TALK ? ' ('.__('site.shop.negotiable').')' : '')),
        'call_mobile' => $big->call_mobile === null ? null : Display::digits((string) preg_replace('/^\+88/', '', $big->call_mobile)),
        'view_days' => ViewingTimes::hoursText($big),
        'view_place' => $big->view_place,
    ], fn ($v) => filled($v));
@endphp
<section class="card mb-4">
    <h2 class="font-semibold mb-2">{{ __('big_listings.sections.facts') }}</h2>
    <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
        @foreach ($rows as $field => $value)
            <dt class="text-gray-500">{{ __('big_listings.fields.'.$field) }}</dt><dd>{{ $value }}</dd>
        @endforeach
    </dl>
</section>
