{{-- M77.04 Reagents used (/panel/diag_reagents/uses): first what waits, one card a bill. Needs $uses, $show (ask, short, all), $counts, $mode, $any. Added by hand (batch 45). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('health.diagnostic.reagent.record'); $bills = Access::allows('health.diagnostic.bill.view'); @endphp
<x-layouts.panel :title="__('diag_reagents.nav.uses')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('diag_reagents.nav.uses') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('diag_reagents.uses_intro') }}</p></div>@if ($may)<a href="{{ route('panel.diag_reagents.uses.create') }}" class="btn-secondary">{{ __('diag_reagents.hand.button') }}</a>@endif</div>
    @include('diag_reagents::partials.nav', ['at' => 'uses'])
    @if (! $any)<p class="card mb-3 max-w-3xl text-sm">{{ __('diag_reagents.no_recipes') }} <a href="{{ route('panel.diag_reagents.tests') }}" class="btn-link !px-0 !py-0">{{ __('diag_reagents.nav.tests') }}</a></p>
    @elseif ($mode === 'off')<p class="card mb-3 max-w-3xl text-sm">{{ __('diag_reagents.mode_off') }}</p>@endif
    <nav class="mb-3 flex flex-wrap gap-2 text-sm">@foreach (['ask', 'short', 'all'] as $key)<a href="{{ route('panel.diag_reagents.uses', ['show' => $key]) }}" @if ($show === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $show === $key, 'bg-gray-100 text-gray-700' => $show !== $key])>{{ __('diag_reagents.show.'.$key) }}@if (($counts[$key] ?? 0) > 0) ({{ Display::number($counts[$key]) }})@endif</a>@endforeach</nav>
    @error('form')<p class="card error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($uses->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('diag_reagents.nothing.'.$show) }}</p>@endif
    @if ($may && $show === 'ask' && $uses->count() > 1)<form method="POST" action="{{ route('panel.diag_reagents.uses.many') }}" class="mb-3">@csrf @foreach ($uses as $use)<input type="hidden" name="uses[]" value="{{ $use->id }}">@endforeach<button type="submit" class="btn-primary">{{ __('diag_reagents.confirm_many', ['n' => Display::number($uses->count())]) }}</button></form>@endif
    <ul class="grid gap-3 lg:grid-cols-2">@foreach ($uses as $use)
        <li class="card !p-4"><p class="mb-2 flex flex-wrap items-baseline justify-between gap-2 text-sm"><a href="{{ route('panel.diag_reagents.uses.show', $use) }}" class="font-semibold text-emerald-800 hover:underline">{{ $use->bill_id === null || $bills ? $use->label() : __('diag_reagents.a_bill') }}</a><span class="text-xs text-gray-600">{{ Display::date($use->day) }} · {{ __('diag_reagents.states.'.$use->state) }}</span></p>
            @if ($may && $use->isOpen())@include('diag_reagents::partials.ask')@else @include('diag_reagents::partials.lines') @endif</li>@endforeach</ul>
    <div class="mt-4">{{ $uses->links() }}</div>
</x-layouts.panel>
