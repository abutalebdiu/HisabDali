{{-- M42.01 Services and prices (/panel/salon_services), by kind, so it reads on a phone. Needs $groups, $any, $offCount, $noPrice, $showOff, $search, $kind, $whom, $kinds. Added by hand (batch 26). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('salon_services.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_services.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('salon_services.intro') }}</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.salon_services.print', array_filter(['for' => $whom === 'all' ? null : $whom])) }}" class="btn-secondary">{{ __('salon_services.nav.print') }}</a>
            @allowed('service.salon.service.manage')
                <a href="{{ route('panel.salon_services.create', ['package' => 1]) }}" class="btn-secondary">+ {{ __('salon_services.new_package') }}</a>
                <a href="{{ route('panel.salon_services.create') }}" class="btn-primary">+ {{ __('salon_services.new') }}</a>
            @endallowed
        </div>
    </div>
    @include('salon_services::partials.nav', ['at' => 'services'])

    @unless ($any)
        <div class="card"><p class="text-gray-600">{{ __('salon_services.none') }}</p>
            @allowed('service.salon.service.manage')<a href="{{ route('panel.salon_services.samples') }}" class="btn-primary mt-3 inline-block">{{ __('salon_services.samples.title') }}</a>@endallowed
        </div>
    @else
        @if ($noPrice > 0 && ! $showOff)
            <p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('salon_services.without_price', ['n' => Display::number($noPrice)]) }}
                @allowed('service.salon.service.manage')<a href="{{ route('panel.salon_services.prices') }}" class="font-medium underline">{{ __('salon_services.nav.prices') }}</a>@endallowed
            </p>
        @endif
        <form method="GET" action="{{ route('panel.salon_services.index') }}" class="mb-4 grid gap-2 sm:flex sm:flex-wrap" role="search">
            @if ($showOff)<input type="hidden" name="show" value="off">@endif
            <input type="search" name="q" value="{{ $search }}" class="input sm:max-w-xs" placeholder="{{ __('salon_services.search') }}" aria-label="{{ __('salon_services.search') }}">
            <div class="flex flex-1 gap-2">
                <select name="kind" class="input sm:max-w-[12rem]" aria-label="{{ __('salon_services.fields.kind') }}"><option value="">{{ __('salon_services.all_kinds') }}</option>@foreach ($kinds as $key => $name)<option value="{{ $key }}" @selected($kind === $key)>{{ $name }}</option>@endforeach</select>
                <select name="for" class="input sm:max-w-[12rem]" aria-label="{{ __('salon_services.fields.for_whom') }}"><option value="">{{ __('salon_services.all_people') }}</option>@foreach (['women', 'men', 'children'] as $key)<option value="{{ $key }}" @selected($whom === $key)>{{ __('salon_services.for_whom.'.$key) }}</option>@endforeach</select>
                <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
            </div>
        </form>

        @forelse ($groups as $key => $services)
            <section class="card mb-4" aria-labelledby="kind-{{ $key }}">
                <h2 id="kind-{{ $key }}" class="font-semibold">{{ __('salon_services.kinds.'.$key) }}</h2>
                <ul class="divide-y divide-gray-100">
                    @foreach ($services as $service)
                        <li class="flex items-start justify-between gap-3 py-3">
                            <div class="min-w-0">
                                @allowed('service.salon.service.manage')<a href="{{ route('panel.salon_services.edit', $service) }}" class="font-medium text-emerald-800 hover:underline">{{ $service->label() }}</a>@else<span class="font-medium">{{ $service->label() }}</span>@endallowed
                                @if ($service->is_package)<span class="ml-1 rounded-full bg-violet-50 px-2 py-0.5 text-xs text-violet-800">{{ __('salon_services.package') }}</span>@endif
                                <p class="text-xs text-gray-600">{{ $service->minutesText() }}@if ($service->for_whom !== 'all') · {{ $service->forWhomLabel() }}@endif @if ($service->note) · {{ $service->note }}@endif</p>
                                @if ($service->is_package)<p class="text-xs text-gray-600">{{ __('salon_services.in_package', ['names' => $service->parts->map(fn ($p) => $p->label())->implode(', ')]) }}</p>@endif
                            </div>
                            <p @class(['shrink-0 text-right tabular-nums', 'font-semibold' => $service->price_paisa !== null, 'text-xs text-amber-800' => $service->price_paisa === null])>{{ $service->priceText() }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="card mb-4 text-gray-600">{{ __('salon_services.none_filter') }}</p>
        @endforelse

        <p class="flex flex-wrap gap-4 text-sm">
            @if ($showOff)<a href="{{ route('panel.salon_services.index') }}" class="btn-link !px-0">{{ __('salon_services.show_on') }}</a>
            @elseif ($offCount > 0)<a href="{{ route('panel.salon_services.index', ['show' => 'off']) }}" class="btn-link !px-0">{{ __('salon_services.show_off', ['n' => Display::number($offCount)]) }}</a>@endif
            @allowed('service.salon.service.manage')<a href="{{ route('panel.salon_services.samples') }}" class="btn-link !px-0">{{ __('salon_services.samples.title') }}</a>@endallowed
        </p>
    @endunless
</x-layouts.panel>
