{{-- M83.01 By generic: what the shop has of it, other brands beside. Written by hand (batch 46). Needs $q, $groups. --}}
<x-layouts.panel :title="__('med_goods.search.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('med_goods.search.title') }}</h1>
    @include('feed_goods::partials.nav', ['at' => 'search'])
    <form method="GET" action="{{ route('panel.med_goods.search') }}" class="mb-2 flex max-w-2xl gap-2" role="search">
        <input type="search" name="q" value="{{ $q }}" class="input min-w-0 text-lg" placeholder="{{ __('med_goods.search.label') }}" aria-label="{{ __('med_goods.search.label') }}" maxlength="100" autofocus autocomplete="off">
        <button type="submit" class="btn-primary">{{ __('med_goods.search.button') }}</button>
    </form>
    @if ($q === '')
        <p class="text-sm text-gray-600">{{ __('med_goods.search.help') }}</p>
    @elseif ($groups === [])
        <p class="card max-w-2xl text-gray-600">{{ __('med_goods.search.none') }}</p>
    @else
        <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('med_goods.ask_line') }}</p>
        <div class="max-w-2xl space-y-4">
            @foreach ($groups as $group)
                <section class="card"><h2 class="font-semibold">{{ $group['generic'] !== '' ? $group['generic'] : __('med_goods.search.no_generic') }}</h2>@include('med_goods::partials.blocks')</section>
            @endforeach
        </div>
    @endif
</x-layouts.panel>
