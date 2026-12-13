{{--
    M05.01 Farm profile (PG-A16 "আমার খামার"): name and place (business
    profile, M02), the four farm facts, land by how it is held, land in
    use, main crops (last year), farm photos (M34.01, owner = business).
    Every total is worked out on reading (BR-M05.01-02). Added by hand.
--}}
@php
    use App\Support\Display;
    use App\Modules\Assets\Support\AreaUnits;
    use App\Support\Fields\CustomFields;
    $show = fn (float $dec) => AreaUnits::show($dec, $business);
    $values = (array) ($business->settings ?? []);
    $en = app()->getLocale() === 'en';
    $place = \App\Support\Site\Upazilas::label($business->district, $business->upazila).', '.(\App\Support\Site\Locations::district($business->district)[$en ? 'en' : 'bn'] ?? $business->district);
@endphp

<x-layouts.panel :title="__('farm.title')">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ $business->name }}</h1>
            <p class="text-sm text-gray-600">{{ $place }}</p>
        </div>
        @allowed('agri.farm.farm.update')
            <a href="{{ route('panel.farm.edit') }}" class="btn-secondary">{{ __('farm.edit') }}</a>
        @endallowed
    </div>
    <p class="help">{{ __('farm.owner_edits_name') }}</p>

    @if ($unitMissing)
        <p class="mt-3 rounded-xl bg-amber-50 text-amber-800 text-sm p-3">{{ __('farm.display_unit_missing') }}</p>
    @endif

    <div class="grid gap-4 lg:grid-cols-3 mt-4">
        <div class="lg:col-span-2 space-y-4">
            <section class="card" aria-labelledby="land-title">
                <div class="flex items-center justify-between">
                    <h2 id="land-title" class="font-semibold">{{ __('farm.land_title') }}</h2>
                    @allowed('agri.farm.plot.view')
                        <a href="{{ route('panel.plots.index') }}" class="btn-link text-sm">{{ __('farm.see_plots') }}</a>
                    @endallowed
                </div>
                @if ($land['plots'] === 0)
                    <p class="text-sm text-gray-600 mt-2">{{ __('farm.no_plots') }}</p>
                    @allowed('agri.farm.plot.create')
                        <a href="{{ route('panel.plots.create') }}" class="btn-primary mt-3">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('plots.new') }}</a>
                    @endallowed
                @else
                    <div class="mt-3 rounded-2xl bg-emerald-50 p-4">
                        <p class="text-sm text-gray-600">{{ __('farm.total_land', ['n' => Display::number($land['plots'])]) }}</p>
                        <p class="text-2xl font-bold text-emerald-800 mt-1">{{ $show($land['total']) }}</p>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-2 text-sm">
                        @foreach (['own', 'lease', 'borga'] as $key)
                            <div class="rounded-xl border border-gray-100 p-3">
                                <dt class="text-gray-500">{{ __('assets.ownerships.'.$key) }}</dt>
                                <dd class="font-medium mt-0.5">{{ $show($land[$key]) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($land['unknown'] > 0)
                        <p class="help">{{ __('farm.unknown_area', ['n' => Display::number($land['unknown'])]) }}</p>
                    @endif

                    @if ($use['available'])
                        <p class="mt-3 text-sm">{{ __('plots.land_in_use', ['used' => Display::quantity($use['used']), 'planned' => Display::quantity($use['planned']), 'free' => Display::quantity($use['free'])]) }}</p>
                        @if ($use['used'] > $land['total'])
                            <p class="help !text-amber-700">{{ __('plots.over_used', ['extra' => Display::quantity(round($use['used'] - $land['total'], 4))]) }}</p>
                        @endif
                    @endif
                @endif
            </section>

            <section class="card">
                <h2 class="font-semibold">{{ __('farm.main_crops') }}</h2>
                @if ($mainCrops === [])
                    <p class="text-sm text-gray-500 mt-2">{{ __('farm.no_crops') }}</p>
                @else
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($mainCrops as $crop)
                            <span class="rounded-full bg-emerald-50 text-emerald-800 px-3 py-1 text-sm">{{ $crop }}</span>
                        @endforeach
                    </div>
                @endif
            </section>

            @include('documents::partials.attached', ['owner' => $business, 'only' => 'photos'])
        </div>

        <aside class="space-y-4">
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('farm.facts_title') }}</h2>
                <dl class="mt-3 space-y-3">
                    @foreach ($facts as $key => $field)
                        <div>
                            <dt class="text-gray-500">{{ $field->label() }}</dt>
                            <dd class="font-medium">{{ array_key_exists($key, $values) && $values[$key] !== null && $values[$key] !== '' ? CustomFields::display($field, $values[$key]) : '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </aside>
    </div>
</x-layouts.panel>
