{{-- M15.14 The shop's filters for vehicles and machines; part of site.partials.shop-filters. Needs $filters. Added by hand (batch 17). --}}
@php
    use App\Modules\BigListings\Models\BigListing;
    use App\Modules\BigListings\Support\BigFilter;
    use App\Support\Display;

    $choices = BigFilter::choices();
    $lists = ['vkind' => ['kind', $choices['kinds']], 'vbrand' => ['brand', $choices['brands']], 'vstate' => [null, collect(BigListing::CONDITIONS)->mapWithKeys(fn ($c) => [$c => __('big_listings.options.condition.'.$c)])->all()]];
@endphp
<fieldset>
    <legend class="text-sm font-semibold text-gray-900">{{ __('big_listings.site.filters') }}</legend>
    <div class="mt-3 space-y-3">
        @foreach ($lists as $key => [$word, $options])
            @if ($options !== [] || isset($filters->big[$key]))
                <label class="block"><span class="mb-1 block text-xs text-gray-500">{{ $word === null ? __('big_listings.fields.condition') : __('big_listings.site.'.$word) }}</span>
                    <select name="{{ $key }}" class="input h-10">
                        <option value="">{{ __('big_listings.site.any') }}</option>
                        @foreach ($options as $value => $label)<option value="{{ $value }}" @selected(($filters->big[$key] ?? null) === (string) $value)>{{ $label }}</option>@endforeach
                    </select></label>
            @endif
        @endforeach
        <div class="grid grid-cols-2 gap-2">
            @foreach (['vfrom' => 'year_from', 'vto' => 'year_to'] as $key => $word)
                <label class="block"><span class="mb-1 block text-xs text-gray-500">{{ __('big_listings.site.'.$word) }}</span><input type="text" inputmode="numeric" name="{{ $key }}" maxlength="4" value="{{ isset($filters->big[$key]) ? Display::digits((string) $filters->big[$key]) : '' }}" class="input h-10"></label>
            @endforeach
        </div>
    </div>
</fieldset>
