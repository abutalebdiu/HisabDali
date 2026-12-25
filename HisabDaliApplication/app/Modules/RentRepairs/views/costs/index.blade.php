{{-- M55.06 The costs of the houses in a month. Needs what RentCostController::index gives. No rent and no profit here: a caretaker sees this page. Added by hand (batch 34). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    // Older entries and those of others only for who may reverse entries (Costs::mayChange).
    $any = Access::allows('core.ledger.voucher.reverse'); $me = (string) auth()->id();
    $m = $month->format('Y-m'); $here = fn (array $with, string $to = 'index') => route('panel.rent_costs.'.$to, array_filter($with + ['month' => $m, 'house' => $house])); $chip = fn (bool $on) => 'shrink-0 rounded-lg border px-3 py-1.5 '.($on ? 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' : 'border-gray-200');
@endphp
<x-layouts.panel :title="__('rent_costs.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('rent_costs.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('rent_costs.help') }}</p></div>
        <div class="flex flex-wrap gap-2">@if ($may['repair_record'])<a href="{{ route('panel.rent_costs.create') }}" class="btn-primary">+ {{ __('rent_costs.add') }}</a>@endif @if ($rows !== [])<a href="{{ $here([], 'print') }}" class="btn-secondary">{{ __('rent_houses.print') }}</a>@if ($may['excel'])<a href="{{ $here(['export' => 'xlsx'], 'print') }}" class="btn-secondary">Excel</a>@endif @endif</div>
    </div>
    @include('rent_repairs::partials.nav', ['at' => 'costs'])
    <div class="max-w-3xl space-y-4">
        <div class="flex items-center justify-between gap-2"><a href="{{ $here(['month' => $before]) }}" class="btn-secondary !px-3">← {{ __('rent_costs.before') }}</a><strong>{{ Fmt::month($m) }}</strong>@if ($after)<a href="{{ $here(['month' => $after]) }}" class="btn-secondary !px-3">{{ __('rent_costs.after') }} →</a>@else<span class="w-20"></span>@endif</div>
        @if (count($houses) > 1)<p class="flex gap-2 overflow-x-auto pb-1 text-sm"><a href="{{ $here(['house' => '']) }}" class="{{ $chip($house === null) }}">{{ __('rent_houses.every') }}</a>@foreach ($houses as $id => $name)<a href="{{ $here(['house' => $id]) }}" class="{{ $chip($house === (string) $id) }}">{{ $name }}</a>@endforeach</p>@endif
        @if ($rows === [])<p class="card text-gray-600">{{ __('rent_costs.none') }}</p>@else
            <section class="card"><p class="flex justify-between text-lg font-semibold"><span>{{ __('rent_costs.total') }}</span><span class="tabular-nums">{{ Money::show($total) }}</span></p><dl class="mt-2 space-y-1 text-sm">@foreach ($heads as $name => $sum)<div class="flex justify-between"><dt>{{ $name }}</dt><dd class="tabular-nums">{{ Money::show($sum) }}</dd></div>@endforeach</dl></section>
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $r)
                <li class="flex items-start gap-3 px-4 py-3 text-sm"><span class="min-w-0 flex-1"><strong class="block text-base">{{ $r['heads'] }}</strong><span class="block text-gray-600">{{ Display::date(CarbonImmutable::parse($r['day'])) }} · {{ $r['place'] }}@if ($r['who']) · {{ $r['who'] }}@endif</span>@if ($r['words'])<span class="block break-words text-gray-700">{{ $r['words'] }}</span>@endif
                    <span class="mt-1 flex flex-wrap gap-x-3">@if ($r['repair_id'])<a href="{{ route('panel.rent_repairs.show', $r['repair_id']) }}" class="underline">{{ __('rent_costs.repair') }}</a>@endif @if ($r['photo'])<a href="{{ route('panel.rent_costs.photo', $r['id']) }}" target="_blank" rel="noopener" class="underline">{{ __('rent_costs.receipt') }}</a>@endif @if ($may['repair_record'] && $r['posted'] && ! $r['tax'] && ($any || $r['created_by'] === $me))<a href="{{ route('panel.rent_costs.edit', $r['id']) }}" class="underline">{{ __('ui.edit') }}</a>@endif</span></span>
                    <strong class="shrink-0 text-base tabular-nums">{{ Money::signed($r['paisa']) }}</strong></li>
            @endforeach</ul>
        @endif
        @allowed('core.ledger.expense.view')<p class="text-sm text-gray-600">{{ __('rent_costs.more') }} <a href="{{ route('panel.expenses.index') }}" class="underline">{{ __('rent_costs.more_link') }}</a></p>@endallowed
    </div>
</x-layouts.panel>
