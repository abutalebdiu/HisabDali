{{-- M50.04, M51.03 Big repairs, or projects and events. Needs what WorkController::index() gives. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('community_works.'.$k, $v); @endphp
<x-layouts.panel :title="$t('title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $t('title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ $t('intro') }}</p></div>
        @if ($may)<a href="{{ $to('create') }}" class="btn-primary">+ {{ $t('new') }}</a>@endif</div>
    @include('community_works::partials.nav', ['at' => 'index'])
    @if ($works->isEmpty() && $q === '')<p class="card text-gray-600">{{ $t('none') }}</p>
    @else
        <form method="GET" class="mb-3 flex gap-2"><label for="q" class="sr-only">{{ $w('search') }}</label><input type="search" id="q" name="q" value="{{ $q }}" placeholder="{{ $w('search') }}" class="input max-w-xs"><button type="submit" class="btn-secondary">{{ $w('look') }}</button></form>
        @if ($works->isEmpty())<p class="card text-gray-600">{{ $w('not_found') }}</p>@endif
        <div class="grid gap-3 sm:grid-cols-2">@foreach ($works as $p)
            @php $sum = $figures[(string) $p->getKey()]; @endphp
            <a href="{{ $to('show', $p) }}" class="card block hover:bg-gray-50"><span class="block text-lg font-semibold text-emerald-800">{{ $p->name }}</span><span class="block text-sm text-gray-600">@if ($p->is_event){{ $w('event') }} · @endif{{ $p->stateLabel() }} · {{ Display::date($p->starts_on) }}@if ($p->fund) · {{ $p->fund->name }}@endif</span>
                <span class="mt-1 block text-sm">{{ $w('spent') }} <strong class="tabular-nums">{{ Money::signed($sum['spent']) }}</strong>@if ($p->budget_paisa) / {{ Money::show($p->budget_paisa) }}@endif @if ($sum['given'] !== 0) · {{ $w('given') }} <strong class="tabular-nums">{{ Money::signed($sum['given']) }}</strong>@endif</span></a>
        @endforeach</div>
        <div class="mt-3">{{ $works->links() }}</div>
    @endif
</x-layouts.panel>
