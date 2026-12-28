{{-- M65.03 The commission of a time (/panel/mfs_commissions). Needs what MfsCommissionController::index gives. Added by hand (batch 39). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\MfsCommissions\Support\CommissionReport; use App\Support\Display; @endphp
<x-layouts.panel :title="__('mfs_commissions.title')">
    @include('mfs_floats::partials.nav', ['at' => 'commissions'])
    @include('mfs_commissions::partials.nav', ['at' => 'report'])
    @if ($none)<p class="card mb-4 max-w-3xl text-gray-600">{{ __('mfs_commissions.rates.no_floats') }} <a href="{{ route('panel.mfs_floats.index') }}" class="underline">{{ __('mfs_commissions.floats') }}</a></p>
    @elseif ($unasked->isNotEmpty())
        <p class="mb-4 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">{{ __('mfs_commissions.report.unasked') }} {{ $unasked->pluck('name')->implode(', ') }}. <a href="{{ route('panel.mfs_commission_rates.index') }}" class="font-medium underline">{{ __('mfs_commissions.nav.rates') }}</a></p>
    @endif
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('mfs_commissions.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (CommissionReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('mfs_commissions.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @if ($manage && ! $none)<p class="mb-3"><a href="{{ route('panel.mfs_commissions.create') }}" class="btn-primary">+ {{ __('mfs_commissions.received.title') }}</a></p>@endif
    @include('reports::partials.table', ['money' => true])
    <div class="mb-4 max-w-3xl space-y-1 text-sm text-gray-600">
        @if ($unrated > 0)<p class="text-amber-800">{{ __('mfs_commissions.report.unrated_n', ['n' => Display::number($unrated)]) }}</p>@endif
        <p>{{ __('mfs_commissions.report.help') }}</p><p>{{ __('mfs_commissions.report.more_help') }}</p>
    </div>
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('mfs_commissions.booked.title') }}</h2>
        <dl class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($booked as $key => $sum)@if ($key === 'total' || $sum !== 0)<div @class(['flex justify-between gap-3 py-2', 'font-semibold' => $key === 'total'])><dt>{{ __('mfs_commissions.booked.'.$key) }}</dt><dd class="tabular-nums">{{ Money::signed($sum) }}</dd></div>@endif @endforeach
        </dl>
        <p class="help">{{ __('mfs_commissions.booked.help') }}</p>
        <p class="mt-2 text-sm">@if ($costs)<a href="{{ route('panel.expenses.index') }}" class="underline">{{ __('mfs_commissions.booked.costs') }}</a>@else{{ __('mfs_commissions.booked.costs_words') }}@endif</p>
    </section>
    @if ($received->isNotEmpty())
        <section class="card max-w-3xl"><h2 class="font-semibold">{{ __('mfs_commissions.received.list') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($received as $r)
                <li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0"><span class="block font-medium">{{ $r->float->name }}, {{ __('mfs_commissions.received.for', ['days' => $r->days()]) }}</span><span class="block text-gray-600">{{ __('mfs_commissions.received.came', ['day' => Display::date($r->came_on), 'where' => app()->getLocale() === 'en' ? ($r->account->name_en ?: $r->account->name_bn) : $r->account->name_bn]) }}</span>
                    @if ($r->stands() && $mayUndo)@include('mfs_commissions::partials.undo', ['action' => route('panel.mfs_commissions.undo', $r)])@endif</span>
                    <span class="shrink-0 text-right"><span @class(['tabular-nums', 'font-semibold' => $r->stands(), 'text-gray-400 line-through' => ! $r->stands()])>{{ Money::show($r->amount_paisa) }}</span>@unless ($r->stands())<span class="block text-red-700">{{ __('mfs_commissions.undo.undone') }}</span>@endunless</span></li>
            @endforeach</ul></section>
    @endif
</x-layouts.panel>
