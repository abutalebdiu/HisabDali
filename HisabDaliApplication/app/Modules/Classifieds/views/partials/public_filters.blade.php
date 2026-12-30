{{--
    M80.04 The filters of the ads, for the lists and the ads part of the search; a plain form, closed on a phone.
    Needs $filters (AdFilters), $action (address of the form), $extra (what else stands in the address) and, for lists of
    every category, $options (AdTree::options() by key). Added by hand (batch 20).
--}}
@php
    use App\Modules\Classifieds\Support\AdFilters; use App\Modules\Classifieds\Support\AdTree; use App\Modules\Classifieds\Support\AdVehicles; use App\Modules\Classifieds\Support\OptionLines;
    use App\Support\Display; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog; use App\Support\Site\Unions; use App\Support\Site\Upazilas;
    $category = $filters->category;
    $used = ! $filters->isPlain() || $filters->picked;
    $brands = $category ? AdFilters::brandOptions($category) : [];
    $models = $category && $filters->brand ? AdFilters::modelsOf($category, $filters->brand) : [];
    $conditions = $category ? AdTree::conditions($category) : [];
    $place = $filters->division !== null ? 'division:'.$filters->division : $filters->district;
    $by = ['person' => __('ads_public.filter.person'), 'business' => __('ads_public.filter.'.(AdVehicles::isOne($category) ? 'showroom' : 'business'))];
    $figure = fn ($n) => $n === null ? '' : Display::digits((string) $n);
@endphp
<details id="ad_filters" class="group rounded-2xl border border-gray-200 bg-white shadow-sm" @if ($used) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-4 py-3 font-semibold text-gray-900">
        <span class="flex items-center gap-2">@include('site.partials.icon', ['name' => 'filter', 'class' => 'h-5 w-5 text-violet-700']) {{ __('market.filters.title') }}</span>
        @if ($used)<span class="rounded-full bg-violet-50 px-2 py-0.5 text-xs font-medium text-violet-700">{{ __('ads_public.filter.on') }}</span>@endif
    </summary>
    <form method="GET" action="{{ $action }}" class="space-y-4 border-t border-gray-100 p-4">
        @foreach ($extra + ($filters->words !== '' ? ['q' => $filters->words] : []) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        @isset($options)
            <div>
                <label for="ad_in" class="label">{{ __('ads_public.filter.category') }}</label>
                <select id="ad_in" name="in" class="input h-11">
                    <option value="">{{ __('ads_public.filter.all') }}</option>
                    @foreach ($options as $main)
                        <option value="{{ $main->key }}" @selected($category?->key === $main->key)>{{ $main->icon }} {{ $main->label() }}</option>
                        @foreach ($main->children as $child)<option value="{{ $child->key }}" @selected($category?->key === $child->key)>· {{ $child->label() }}</option>@endforeach
                    @endforeach
                </select>
            </div>
        @endisset
        <div>
            <label for="ad_district" class="label">{{ __('ads_public.place.label') }}</label>
            <select id="ad_district" name="district" class="input h-11">
                <option value="all">{{ __('ads_public.place.whole') }}</option>
                @foreach (Locations::divisions() as $key => $division)
                    <optgroup label="{{ __('ads_public.place.division', ['name' => SampleCatalog::t($division)]) }}">
                        <option value="division:{{ $key }}" @selected($place === 'division:'.$key)>{{ __('ads_public.place.whole_division', ['name' => SampleCatalog::t($division)]) }}</option>
                        @foreach (Locations::districts() as $id => $d)@if ($d['division'] === $key)<option value="{{ $id }}" @selected($place === $id)>{{ SampleCatalog::t($d) }}</option>@endif @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        @if ($filters->district)
            <div>
                <label for="ad_upazila" class="label">{{ __('ads_public.place.upazila') }}</label>
                <select id="ad_upazila" name="upazila" class="input h-11">
                    <option value="">{{ __('ads_public.place.any_upazila') }}</option>
                    @foreach (Upazilas::names($filters->district) as $name)<option value="{{ $name }}" @selected($filters->upazila === $name)>{{ Upazilas::label($filters->district, $name) }}</option>@endforeach
                </select>
                @if ($filters->upazila === null)<p class="help">{{ __('storefront.union.after_upazila', ['button' => __('market.filters.apply')]) }}</p>@endif
            </div>
            {{-- M16.02 (batch 50): only where the upazila has unions; another upazila clears it. --}}
            @if ($filters->upazila !== null && Unions::of($filters->district, $filters->upazila) !== [])
                <div id="ad_union_box">
                    <label for="ad_union" class="label">{{ __('storefront.union.label') }}</label>
                    <input type="hidden" name="union_of" value="{{ $filters->upazila }}">
                    <select id="ad_union" name="union" class="input h-11">
                        <option value="">{{ __('storefront.union.any') }}</option>
                        @foreach (Unions::names($filters->district, $filters->upazila) as $name)<option value="{{ $name }}" @selected($filters->union === $name)>{{ Unions::label($filters->district, $filters->upazila, $name) }}</option>@endforeach
                    </select>
                </div>
                <script>for (const id of ['ad_district', 'ad_upazila']) document.getElementById(id).addEventListener('change', () => { document.getElementById('ad_union').value = ''; document.getElementById('ad_union_box').hidden = true; });</script>
            @endif
        @else
            <p class="help">{{ __('ads_public.filter.upazila_after') }}</p>
        @endif
        <div>
            <div class="grid grid-cols-2 gap-2">
                @foreach (['min', 'max'] as $side)
                    <div>
                        <label for="ad_{{ $side }}" class="label">{{ __('market.filters.'.$side) }}</label>
                        <input id="ad_{{ $side }}" name="{{ $side }}" inputmode="numeric" maxlength="14" value="{{ $filters->{$side} === null ? '' : Display::number(SampleCatalog::lakhs($filters->{$side})) }}" placeholder="৳" class="input h-11">
                    </div>
                @endforeach
            </div>
            <p class="help">{{ __('market.filters.digits') }}</p>
        </div>
        <div>
            <label for="ad_by" class="label">{{ __('ads_public.filter.by') }}</label>
            <select id="ad_by" name="by" class="input h-11">
                <option value="">{{ __('market.filters.any') }}</option>
                @foreach ($by as $key => $name)<option value="{{ $key }}" @selected($filters->by === $key)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 text-sm font-medium text-gray-700"><input type="checkbox" name="verified" value="1" @checked($filters->verified) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ __('ads_public.filter.verified') }}</label>
        @if ($conditions)
            <div>
                <label for="ad_condition" class="label">{{ __('market.filters.condition') }}</label>
                <select id="ad_condition" name="condition" class="input h-11">
                    <option value="">{{ __('market.filters.any') }}</option>
                    @foreach ($conditions as $key => $names)<option value="{{ $key }}" @selected($filters->condition === (string) $key)>{{ OptionLines::label($names) }}</option>@endforeach
                </select>
            </div>
        @endif
        @if ($brands)
            <div>
                <label for="ad_brand" class="label">{{ __('ads_public.filter.brand') }}</label>
                <select id="ad_brand" name="brand" class="input h-11">
                    <option value="">{{ __('market.filters.any') }}</option>
                    @foreach ($brands as $key => $name)<option value="{{ $key }}" @selected($filters->brand === (string) $key)>{{ $name }}</option>@endforeach
                </select>
                @if (! $filters->brand)<p class="help">{{ __('ads_public.filter.model_after') }}</p>@endif
            </div>
        @endif
        @if ($models)
            <div>
                <label for="ad_model" class="label">{{ __('ads_public.filter.model') }}</label>
                <select id="ad_model" name="model" class="input h-11">
                    <option value="">{{ __('market.filters.any') }}</option>
                    @foreach ($models as $name)<option value="{{ $name }}" @selected($filters->model === $name)>{{ $name }}</option>@endforeach
                </select>
            </div>
        @endif
        @foreach ($filters->fields as $field)
            @php $chosen = $filters->details[$field->key] ?? null; $id = 'ad_f_'.$field->key; @endphp
            @if (in_array($field->type, ['number', 'year'], true))
                <fieldset>
                    <legend class="label">{{ $field->label() }}@if ($field->unitLabel()) ({{ $field->unitLabel() }})@endif</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (['from', 'to'] as $side)
                            <input name="f[{{ $field->key }}][{{ $side }}]" inputmode="decimal" maxlength="12" value="{{ $figure($chosen[$side] ?? null) }}" aria-label="{{ $field->label() }}: {{ __('ads_public.filter.'.($field->type === 'year' ? 'year_' : '').$side) }}" placeholder="{{ __('ads_public.filter.'.($field->type === 'year' ? 'year_' : '').$side) }}" class="input h-11">
                        @endforeach
                    </div>
                </fieldset>
            @else
                <div>
                    <label for="{{ $id }}" class="label">{{ $field->label() }}</label>
                    <select id="{{ $id }}" name="f[{{ $field->key }}]" class="input h-11">
                        <option value="">{{ __('market.filters.any') }}</option>
                        @if ($field->type === 'yes_no')
                            <option value="1" @selected($chosen === '1')>{{ __('ads_public.filter.yes') }}</option><option value="0" @selected($chosen === '0')>{{ __('ads_public.filter.no') }}</option>
                        @else
                            @foreach ($field->choiceList() as $key => $names)<option value="{{ $key }}" @selected($chosen === (string) $key)>{{ OptionLines::label($names) }}</option>@endforeach
                        @endif
                    </select>
                </div>
            @endif
        @endforeach
        <div>
            <label for="ad_sort" class="label">{{ __('market.filters.sort') }}</label>
            <select id="ad_sort" name="sort" class="input h-11">
                @foreach (AdFilters::SORTS as $sort)<option value="{{ $sort }}" @selected($filters->sort === $sort)>{{ __('market.filters.sorts.'.$sort) }}</option>@endforeach
            </select>
        </div>
        <button type="submit" class="btn-primary h-11 w-full justify-center">{{ __('market.filters.apply') }}</button>
        @if ($used)<a href="{{ $action.($extra + array_filter(['q' => $filters->words]) === [] ? '' : '?'.http_build_query($extra + array_filter(['q' => $filters->words]))) }}" class="block text-center text-sm font-medium text-gray-500 hover:text-violet-700">{{ __('ads_public.filter.clear') }}</a>@endif
    </form>
</details>
{{-- Wide screens have room for the open box. --}}
<script>if (matchMedia('(min-width: 1024px)').matches) document.getElementById('ad_filters').open = true;</script>
