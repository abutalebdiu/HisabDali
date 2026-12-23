{{-- M45.03 Workers and gang leaders (/panel/con_labour/workers). Needs $workers, $owed, $advance, $total, $filter, $trade, $search, $trades. Added by hand (batch 28). --}}
@php use App\Modules\ConLabour\Support\ConLabourSettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; $adding = $errors->hasAny(['name', 'mobile', 'trade', 'rate', 'note', 'same']); @endphp
<x-layouts.panel :title="__('con_labour.workers.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_labour.workers.title') }}</h1>
    @include('con_labour::partials.nav', ['at' => 'workers'])

    @allowed('service.contractor.labour.manage')
        <details id="add" class="card mb-4 max-w-3xl" @if ($adding || $workers->isEmpty() && $filter === null && $search === '' && $trade === null) open @endif><summary class="cursor-pointer font-semibold">+ {{ __('con_labour.buttons.add_worker') }}</summary>
            <form method="POST" action="{{ route('panel.con_labour.worker.store') }}" class="mt-3 space-y-3" novalidate>@csrf
                @include('con_labour::partials.worker_form', ['w' => null])
                @error('same')<div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="alert"><p>{{ $message }}</p><label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="same" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600">{{ __('con_labour.workers.same') }}</label></div>@enderror
                <button type="submit" class="btn-primary">{{ __('con_labour.buttons.add') }}</button>
            </form>
        </details>
    @endallowed

    <p class="mb-3 text-sm">{{ __('con_labour.workers.total') }}: <strong class="tabular-nums">{{ Money::show($total) }}</strong>@if ($advance !== []) · {{ __('con_labour.workers.advance_total') }}: <strong class="tabular-nums">{{ Money::show(array_sum($advance)) }}</strong>@endif</p>
    <form method="GET" action="{{ route('panel.con_labour.workers') }}" class="mb-3 flex flex-wrap gap-2" role="search">
        <input type="search" name="q" value="{{ $search }}" class="input sm:max-w-xs" placeholder="{{ __('con_labour.workers.search') }}" aria-label="{{ __('ui.search') }}">
        <select name="trade" class="input !w-auto max-w-full" aria-label="{{ __('con_labour.fields.trade') }}"><option value="">{{ __('con_labour.every_trade') }}</option>@foreach ($trades as $key => $words)<option value="{{ $key }}" @selected($trade === $key)>{{ $words }}</option>@endforeach</select>
        <select name="filter" class="input !w-auto" aria-label="{{ __('con_labour.workers.all') }}"><option value="">{{ __('con_labour.workers.all') }}</option>@foreach (['owed', 'advance', 'left'] as $key)<option value="{{ $key }}" @selected($filter === $key)>{{ __('con_labour.workers.'.$key) }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($workers->isEmpty())<p class="card text-gray-600">{{ __('con_labour.workers.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($workers as $w) @php $o = $owed[(string) $w->party_id] ?? 0; @endphp
                <li><a href="{{ route('panel.con_labour.worker', $w) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block font-medium">{{ $w->name() }}</span><span class="text-sm text-gray-600">{{ ConLabourSettings::tradeLabel($w->skill) }} · {{ $w->daily_rate_paisa ? __('con_labour.per_day', ['sum' => Money::show((int) $w->daily_rate_paisa)]) : __('con_labour.no_rate') }}</span></span>
                    <span class="shrink-0 text-right text-sm">@if ($o !== 0)<span class="block text-xs text-gray-600">{{ __($o > 0 ? 'con_labour.owed' : 'con_labour.over_paid') }}</span><span @class(['font-semibold tabular-nums', 'text-rose-700' => $o > 0])>{{ Money::show(abs($o)) }}</span>@else<span class="text-gray-500">{{ __('con_labour.nothing_owed') }}</span>@endif @if (isset($advance[(string) $w->party_id]))<span class="block text-xs text-amber-800">{{ __('con_labour.advance.left') }} {{ Money::show($advance[(string) $w->party_id]) }}</span>@endif</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $workers->links() }}</div>
    @endif
</x-layouts.panel>
