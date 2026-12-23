{{-- M30.02 The two questions before the form: what happened, and of which one. Needs $kind, $of, $holders (Units::holders), $together. Added by hand (batch 25). --}}
@php
    use App\Modules\LivestockBooks\Models\LivestockTrade; use App\Support\Display;
    $go = fn (array $q) => route('panel.livestock_books.trades.create', array_filter($q + ['kind' => $kind, 'of' => $of]));
    $groups = ['animals' => $holders->filter(fn ($h) => $h->unit->isAnimal()), 'batches' => $holders->filter(fn ($h) => $h->batch && ! $h->unit->isPond()), 'ponds' => $holders->filter(fn ($h) => $h->unit->isPond())];
    $big = 'card block !p-4 hover:border-emerald-600';
@endphp
<x-layouts.panel :title="__('livestock_books.trades_title')">
    <a href="{{ route('panel.livestock_books.trades.index') }}" class="btn-link !px-0">← {{ __('livestock_books.trades_title') }}</a>
    @if ($holders->isEmpty())
        <div class="card mt-2"><p class="text-gray-600">{{ __('livestock_books.none_running') }}</p>@if (Route::has('panel.livestock.index'))@allowed('agri.livestock.unit.view')<a href="{{ route('panel.livestock.index') }}" class="btn-primary mt-3">{{ __('livestock_books.add_unit') }}</a>@endallowed @endif</div>
    @elseif ($kind === null)
        <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('livestock_books.choose_kind') }}</h1>
        <div class="grid max-w-3xl gap-3 sm:grid-cols-2">@foreach (LivestockTrade::KINDS as $k)<a href="{{ $go(['kind' => $k]) }}" class="{{ $big }}"><span class="block text-lg font-semibold">{{ __('livestock_books.trades.'.$k) }}</span><span class="text-sm text-gray-600">{{ __('livestock_books.trade_help.'.$k) }}</span></a>@endforeach</div>
    @else
        <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('livestock_books.new.'.$kind) }}</h1>
        <p class="mb-4 text-gray-600">{{ __('livestock_books.choose_of') }}</p>
        @if ($together !== [])
            <h2 class="mb-2 text-sm font-semibold text-gray-600">{{ __('livestock_books.groups.together') }}</h2>
            <div class="mb-2 grid max-w-3xl gap-2 sm:grid-cols-2">@foreach ($together as $key)<a href="{{ $go(['of' => $key]) }}" class="{{ $big }} font-medium">{{ __('livestock_books.together_'.substr($key, 4)) }}</a>@endforeach</div>
            <p class="help mb-4 max-w-3xl">{{ __('livestock_books.together_help') }}</p>
        @endif
        @foreach ($groups as $group => $list)
            @continue ($list->isEmpty())
            <h2 class="mb-2 text-sm font-semibold text-gray-600">{{ __('livestock_books.groups.'.$group) }}</h2>
            <div class="mb-4 grid max-w-3xl gap-2 sm:grid-cols-2">@foreach ($list as $h)<a href="{{ $go(['of' => $h->key]) }}" class="{{ $big }}"><span class="block font-medium">{{ $h->label }}</span><span class="text-sm text-gray-600">{{ $h->unit->kindName() }}@if ($h->batch) · {{ __($h->heads->estimated ? 'livestock_books.about' : 'livestock_books.alive', ['n' => Display::number($h->alive)]) }}@endif</span></a>@endforeach</div>
        @endforeach
    @endif
</x-layouts.panel>
