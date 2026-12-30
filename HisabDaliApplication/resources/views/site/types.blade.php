{{-- PG-P11 All business types: search, group filter, a card per type. --}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; @endphp

<x-layouts.site :title="__('site.types.title')">
    @include('site.partials.page-head', ['heading' => __('site.types.title'), 'intro' => __('site.types.intro')])

    <section class="mx-auto max-w-6xl px-4 py-10">
        <form method="GET" action="{{ route('site.types') }}" role="search" class="relative">
            <label for="type_q" class="sr-only">{{ __('site.types.search') }}</label>
            <span class="pointer-events-none absolute left-5 top-4 text-gray-400">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-6 w-6'])</span>
            @if ($group)<input type="hidden" name="group" value="{{ $group }}">@endif
            <input id="type_q" type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="{{ __('site.types.search') }}" class="h-14 w-full rounded-2xl border border-gray-300 bg-white pl-14 pr-32 text-base shadow-lg outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200">
            <button type="submit" class="btn-primary absolute right-2 top-2 h-10 w-28 justify-center">{{ __('ui.search') }}</button>
        </form>

        <nav aria-label="{{ __('site.types.title') }}" class="mt-6 flex flex-wrap gap-2 text-sm">
            <a href="{{ route('site.types', array_filter(['q' => $query])) }}" @class(['whitespace-nowrap rounded-full px-4 py-2 font-medium', 'bg-emerald-600 text-white' => $group === null, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $group !== null])>{{ __('site.types.all') }}</a>
            @foreach ($groups as $key => $g)
                <a href="{{ route('site.types', array_filter(['group' => $key, 'q' => $query])) }}" @class(['whitespace-nowrap rounded-full px-4 py-2 font-medium', 'bg-emerald-600 text-white' => $group === $key, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $group !== $key])>{{ $g['icon'] }} {{ C::t($g) }}</a>
            @endforeach
        </nav>

        <p class="mt-6 text-sm text-gray-500">{{ __('site.types.count', ['count' => Display::number(count($types))]) }}</p>

        @if ($types === [])
            <div class="mt-4 flex flex-col items-center gap-3 rounded-2xl border border-gray-200 bg-white p-10 text-center shadow-sm">
                @include('site.partials.icon-tile', ['icon' => 'search'])
                <p class="font-medium text-gray-900">{{ __('site.types.none') }}</p>
                <p class="max-w-md text-sm text-gray-600">{{ __('site.types.none_hint') }}</p>
            </div>
        @else
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($types as $type)
                    <a href="{{ route('site.type', $type['code']) }}" class="group flex items-start gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-emerald-400 hover:shadow-md">
                        @include('site.partials.icon-tile', ['emoji' => $type['icon']])
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold leading-snug text-gray-900 group-hover:text-emerald-700">{{ C::t($type) }}</p>
                            <p class="mt-1 text-xs text-gray-500">{{ $groups[$type['group']]['icon'] }} {{ C::t($groups[$type['group']]) }}@if ($type['status'] === 'coming') <span class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-amber-800 ring-1 ring-inset ring-amber-200">{{ __('business_types.coming_soon') }}</span>@endif</p>
                            <p class="mt-3 flex items-center gap-1 text-sm font-medium text-emerald-700">{{ __('site.types.open') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</p>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    @include('site.partials.cta')
</x-layouts.site>
