{{-- M44.01 Licences of the agency and rules about papers (/panel/travel_packages/settings). Needs $settings, $business, $over. Added by hand (batch 27). --}}
@php
    use App\Modules\TravelPackages\Support\TravelSettings; use App\Support\Access\Access;
    $f = fn (string $k) => __('travel_packages.settings.fields.'.$k); $kinds = ['agency' => 'travel_agency_licence', 'tour' => 'tour_operator_licence', 'hajj' => 'hajj_licence', 'umrah' => 'umrah_licence'];
    $papers = Access::allows('core.document.document.create') && Access::allows('core.business.profile.view');
@endphp
<x-layouts.panel :title="__('travel_packages.settings.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('travel_packages.settings.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('travel_packages.settings.intro') }}</p>
    @include('travel_packages::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.travel_packages.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card"><h2 class="font-semibold">{{ __('travel_packages.settings.licences') }}</h2><p class="help">{{ __('travel_packages.settings.licences_help') }}</p>
            @foreach (TravelSettings::LICENCES as $key)
                <div class="mt-3 grid gap-3 border-t border-gray-100 pt-3 sm:grid-cols-2">
                    <x-form.text :name="$key.'_no'" :label="$f($key.'_no')" :value="$settings[$key.'_no']" maxlength="60" />
                    <x-form.date :name="$key.'_until'" :label="$f($key.'_until')" :value="$settings[$key.'_until']" />
                    @if (in_array($key, $over, true))<p class="error sm:col-span-2">{{ TravelSettings::warnings($business, [$key])[0] }}</p>@endif
                    @if ($papers)<p class="text-sm sm:col-span-2"><a href="{{ route('panel.documents.create', ['owner' => 'business:'.$business->getKey(), 'kind' => $kinds[$key], 'back' => '/panel/travel_packages/settings']) }}" class="underline">{{ __('travel_packages.settings.paper') }}</a></p>@endif
                </div>
            @endforeach
            @if ($papers)<p class="help mt-2">{{ __('travel_packages.settings.paper_help') }}</p>@endif
        </section>
        <section class="card"><h2 class="font-semibold">{{ __('travel_packages.settings.papers') }}</h2><p class="help mb-3">{{ __('travel_packages.settings.papers_help') }}</p>
            <div class="grid gap-4 sm:grid-cols-2">@foreach (array_keys((array) TravelSettings::get('ranges')) as $key)<x-form.number :name="$key" :decimals="0" :label="$f($key)" :value="$settings[$key]" :help="__('travel_packages.settings.help.'.$key)" required />@endforeach</div>
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
