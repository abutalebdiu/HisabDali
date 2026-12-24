{{-- M50.02 The service charge at a glance (/panel/flat_charges). Needs what ChargeController::index gives. Added by hand (batch 31). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; $came = array_sum($figures); @endphp
<x-layouts.panel :title="__('flat_charges.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('flat_charges.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('flat_charges.help') }}</p></div>
        @if ($total > 0)<div class="flex flex-wrap gap-2">@if ($may['record'])<a href="{{ route('panel.flat_charges.sheet') }}" class="btn-primary">{{ __('flat_charges.buttons.sheet') }}</a>@endif<a href="{{ route('panel.flat_charges.bills') }}" class="btn-secondary">{{ __('flat_charges.buttons.bills') }}</a></div>@endif
    </div>
    @include('flat_charges::partials.nav')
    @if ($total === 0)<p class="card max-w-3xl text-gray-600">{{ __('flat_charges.none_yet') }} @if ($may['flats'])<a href="{{ route('panel.flats.index') }}" class="underline">{{ __('flat_charges.to_flats') }}</a>@endif</p>@else
        <div class="mb-4 grid max-w-3xl gap-3 sm:grid-cols-2">
            <section class="card"><h2 class="text-sm text-gray-600">{{ __('flat_charges.index.came', ['month' => $month]) }}</h2><p class="text-2xl font-semibold tabular-nums">{{ SheetList::sum($came) }}</p>
                @if ($came === 0)<p class="text-sm text-gray-600">{{ __('flat_charges.index.came_none') }}</p>@else<p class="text-xs text-gray-600">@foreach (array_filter($figures) as $kind => $sum){{ $loop->first ? '' : ' · ' }}{{ __('flat_charges.kinds.'.$kind) }} {{ SheetList::sum($sum) }}@endforeach</p>@endif</section>
            <a href="{{ route('panel.flat_charges.dues') }}" class="card block hover:bg-gray-50"><h2 class="text-sm text-gray-600">{{ __('flat_charges.index.owed') }}</h2><p @class(['text-2xl font-semibold tabular-nums', 'text-amber-800' => $owed > 0])>{{ SheetList::sum($owed) }}</p><p class="text-sm text-gray-600">{{ __('flat_charges.index.owed_n', ['n' => Display::number($owing)]) }}</p></a>
        </div>
        @if ($without > 0)<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('flat_charges.index.without', ['n' => Display::number($without)]) }} @if ($may['manage'])<a href="{{ route('panel.flat_charges.rates') }}" class="underline">{{ __('flat_charges.buttons.rates') }}</a>@endif</p>@endif
        <form method="GET" action="{{ route('panel.flat_charges.index') }}" class="mb-3 flex gap-2" role="search"><input type="search" name="q" value="{{ $words }}" placeholder="{{ __('flats.list.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
        @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('ui.no_match') }}</p>@else
            <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $r)
                <li class="flex items-center gap-3 px-4 py-3"><a href="{{ route('panel.flat_charges.flat', $r->flat) }}" class="min-w-0 flex-1"><strong class="text-base text-emerald-800">{{ $r->flat->label() }}</strong> <span class="text-gray-600">{{ $r->party?->name }}</span>
                    <span class="block text-xs text-gray-600">{{ $r->charge === null ? __('flat_charges.no_charge') : __('flat_charges.a_month', ['sum' => SheetList::sum($r->charge + (int) $r->reserve)]) }}</span><span class="block">@include('flat_charges::partials.state', ['state' => $r->state])</span></a>
                    @if ($may['record'])<a href="{{ route('panel.flat_charges.take', $r->flat) }}" class="btn-secondary shrink-0">{{ __('flat_charges.buttons.take') }}</a>@endif</li>
            @endforeach</ul><div class="mt-3">{{ $rows->links() }}</div>
        @endif
        <p class="help mt-3 max-w-3xl">{{ __('flat_charges.accountant') }}</p>
    @endif
</x-layouts.panel>
