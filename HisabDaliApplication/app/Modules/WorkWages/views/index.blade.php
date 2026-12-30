{{-- M70.03, M71.03, M72.03 The people of a trade: done and not reckoned, owed (/panel/…_wages). Needs what WorkWageController::index gives. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $may = $manage && ($hrOn || $contracts !== []); $ready = array_sum(array_map(fn ($p) => $p['hr'] || ! ($hrOn || $p['contract']) ? 0 : $p['n'] - $p['unrated'], $plan['people'])); @endphp
<x-layouts.panel :title="__('work_wages.titles.'.$trade)">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('work_wages.titles.'.$trade) }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('work_wages.intro') }}</p>
    @include('work_wages::partials.nav', ['at' => 'index'])
    <div class="mb-4 flex flex-wrap gap-2">@if ($mayRecord && $people->isNotEmpty())<a href="{{ route($base.'work') }}" @class([$ready > 0 ? 'btn-secondary' : 'btn-primary'])>{{ __('work_wages.nav.work') }}</a>@endif
        @if ($may)<a href="{{ route($base.'reckon') }}" @class([$ready > 0 ? 'btn-primary' : 'btn-secondary'])>{{ __('work_wages.buttons.reckon') }}@if ($ready > 0) ({{ Display::number($ready) }})@endif</a>@endif
        @if ($manage)<a href="{{ route($base.'pay') }}" class="btn-secondary">{{ __('work_wages.buttons.pay') }}</a>@endif @if ($trade === 'garage')<a href="{{ route('panel.garage_mechanics.index') }}" class="btn-secondary">{{ __('garage_mechanics.title') }}</a>@endif</div>
    @include('work_wages::partials.unrated', ['unrated' => $plan['unrated']])
    @if ($people->isEmpty()) @if ($hrOn || \App\Modules\WorkWages\Support\Trades::hasContractors($trade))<p class="card mb-4 max-w-3xl text-gray-600">{{ \App\Modules\WorkWages\Support\Trades::words('none', $trade) }}</p>@endif
    @else
        <ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($people as $id => $p) @php $mine = $plan['people'][$id] ?? null; @endphp
                <li><a href="{{ route($base.'person', $p) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ $p->name }}@if (isset($contracts[$id])) <span class="text-sm font-normal text-gray-600">({{ \App\Modules\WorkWages\Support\Trades::words('sardar', $trade) }})</span>@endif</span>
                    <span class="block text-sm text-gray-600">@if (in_array($id, $hr, true)){{ __('work_wages.hr.short') }}@else{{ __('work_wages.counts', ['ready' => Display::number($mine['n'] ?? 0)]) }}@if (($mine['sum'] ?? 0) > 0) · {{ Money::show($mine['sum']) }}@endif @endif</span></span>
                    <span class="shrink-0 text-right text-sm">@include('work_wages::partials.owed', ['paisa' => $owed[$id] ?? 0])</span></a></li>
            @endforeach
        </ul>
    @endif
    @if ($manage)
        @if ($hrOn)
        <details class="card mb-4 max-w-3xl" @if ($errors->hasAny(['name', 'mobile', 'same_person'])) open @endif><summary class="cursor-pointer font-semibold">{{ \App\Modules\WorkWages\Support\Trades::words('add.title', $trade) }}</summary>
            <form method="POST" action="{{ route($base.'add') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                <x-form.text name="name" :label="__('work_wages.fields.name')" maxlength="100" required /><x-form.mobile name="mobile" :label="__('work_wages.fields.mobile')" />
                @if ($errors->has('same_person'))<div class="sm:col-span-2"><p class="error">{{ $errors->first('same_person') }}</p><x-form.checkbox name="same_person" :label="__('work_wages.add.same')" /></div>@endif
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div></form></details>
        @endif
        <details class="card mb-4 max-w-3xl" @if ($errors->has('since')) open @endif><summary class="cursor-pointer font-semibold">{{ __('work_wages.since.title') }}@if ($since): {{ Display::date(\Illuminate\Support\Carbon::parse($since)) }}@endif</summary>
            <form method="POST" action="{{ route($base.'since') }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.date name="since" :label="__('work_wages.fields.since')" :value="$since" /><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button><p class="help w-full">{{ __('work_wages.since.help') }}</p></form></details>
    @endif
    @if ($pays->isNotEmpty())
        <section class="card max-w-3xl"><h2 class="font-semibold">{{ __('work_wages.pays.last') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($pays as $p)<li class="flex justify-between gap-3 py-2"><a href="{{ route($base.'person', $p->party_id) }}" class="hover:underline">{{ Display::date($p->paid_on) }} · {{ $p->party?->name }}@unless ($p->stands()) <span class="text-red-700">({{ __('work_wages.undone') }})</span>@endunless</a><span @class(['tabular-nums', 'text-gray-400 line-through' => ! $p->stands()])>{{ Money::show($p->amount_paisa) }}</span></li>@endforeach</ul></section>
    @endif
    <p class="mt-4 max-w-3xl text-sm text-gray-600">{{ __('work_wages.once') }}</p>
    @allowed('core.ledger.expense.create')<p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('work_wages.other_costs') }} <a href="{{ route('panel.expenses.create') }}" class="underline">{{ __('work_wages.other_costs_link') }}</a></p>@endallowed
</x-layouts.panel>
