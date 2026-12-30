{{-- M85.05 First page of the hatchery: rounds going on, spawn and fry that are left. Needs $running, $made, $lots, $broods, $any, $has, $mayRecord, $maySell, $mayManage. Added by hand (batch 47). --}}
@php use App\Modules\Hatchery\Support\HatchWords; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('hatchery.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hatchery.title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('hatchery.intro') }}</p>
    @include('hatchery::partials.nav', ['at' => 'home'])
    <p class="mb-4 flex flex-wrap gap-2">
        @if ($mayRecord)<a href="{{ route('panel.hatchery.rounds.create') }}" class="btn-primary">{{ __('hatchery.new_round') }}</a>@endif
        @if ($maySell && $lots->contains(fn ($l) => $l->getAttribute('left') > 0))<a href="{{ route('panel.hatchery.sales.create') }}" class="btn-primary">{{ __('hatchery.new_sale') }}</a>@endif
        @if ($mayRecord)<a href="{{ route('panel.hatchery.broods.create') }}" class="btn-secondary">{{ __('hatchery.new_brood') }}</a>@endif
    </p>

    @if (! $any)
        <p class="card mb-4 max-w-3xl text-gray-600">{{ __('hatchery.first') }}</p>
    @else
        <section class="card mb-4 max-w-3xl !p-0" aria-label="{{ __('hatchery.here') }}"><h2 class="px-4 pt-3 font-semibold">{{ __('hatchery.here') }}</h2>
            @if ($lots->isEmpty())<p class="px-4 py-3 text-sm text-gray-600">{{ __('hatchery.none_here') }}</p>
            @else<ul class="divide-y divide-gray-100">@foreach ($lots as $lot)
                <li><a href="{{ route('panel.hatchery.lots.show', $lot) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="font-medium">{{ HatchWords::lot($lot) }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($lot->day), Display::digits((string) $lot->run?->operation?->code), $lot->spot()])) }}</span></span>
                    <span class="shrink-0 text-right text-lg font-semibold">@if ($lot->getAttribute('nursing'))<span class="text-sm font-normal text-amber-800">{{ __('hatchery.nursing') }}</span>@else{{ HatchWords::left($lot, (int) $lot->getAttribute('left')) }}@endif</span></a></li>
            @endforeach</ul>@endif
        </section>
        @if ($running->isNotEmpty())
            <section class="card mb-4 max-w-3xl !p-0" aria-label="{{ __('hatchery.running') }}"><h2 class="px-4 pt-3 font-semibold">{{ __('hatchery.running') }}</h2>
                <ul class="divide-y divide-gray-100">@foreach ($running as $run)@include('hatchery::rounds._row', ['run' => $run, 'm' => $made[(string) $run->getKey()] ?? null])@endforeach</ul></section>
        @endif
        @if ($broods !== [])
            <section class="card mb-4 max-w-3xl !p-0" aria-label="{{ __('hatchery.nav.broods') }}"><h2 class="px-4 pt-3 font-semibold">{{ __('hatchery.nav.broods') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($broods as $id => $name)<li><a class="block px-4 py-3 hover:bg-gray-50" href="{{ route('panel.hatchery.broods.show', $id) }}">{{ $name }}</a></li>@endforeach</ul></section>
        @endif
    @endif
    @if ($mayManage && ! $any)
        <section class="card max-w-3xl space-y-2 text-sm"><p class="font-medium">{{ __('hatchery.have.ask') }}</p><p class="help">{{ __('hatchery.have.help') }}</p>
            <form method="POST" action="{{ route('panel.hatchery.have') }}">@csrf @method('PUT')<input type="hidden" name="on" value="{{ $has ? 0 : 1 }}"><button type="submit" class="btn-secondary">{{ __($has ? 'hatchery.have.no' : 'hatchery.have.yes') }}</button></form></section>
    @endif
    @if ($has && Route::has('panel.licences.index') && Access::allows('core.document.document.view'))<p class="mt-3 text-sm"><a class="btn-link !px-0" href="{{ route('panel.licences.index') }}">{{ __('hatchery.have.papers') }}</a></p>@endif
</x-layouts.panel>
