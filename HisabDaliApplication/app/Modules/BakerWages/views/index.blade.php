{{-- M67.05 Makers: made and not reckoned, owed (/panel/baker_wages). Needs what BakerWageController::index gives. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $ready = array_sum(array_map(fn ($p) => $p['hr'] ? 0 : $p['batches'] - $p['unrated'], $plan['people'])); @endphp
<x-layouts.panel :title="__('baker_wages.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('baker_wages.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('baker_wages.intro') }}</p>
    @include('baker_wages::partials.nav', ['at' => 'index'])
    @if ($manage)
        <div class="mb-4 flex flex-wrap gap-2">@if ($hrOn)<a href="{{ route('panel.baker_wages.reckon') }}" class="btn-primary">{{ __('baker_wages.buttons.reckon') }}@if ($ready > 0) ({{ Display::number($ready) }})@endif</a>@endif<a href="{{ route('panel.baker_wages.pay') }}" class="btn-secondary">{{ __('baker_wages.buttons.pay') }}</a></div>
        @includeWhen($hrOn, 'baker_wages::partials.whose')
        @includeWhen($hrOn, 'baker_wages::partials.unrated', ['unrated' => $plan['unrated']])
    @endif
    @if ($people->isEmpty()) @if ($hrOn)<p class="card mb-4 max-w-3xl text-gray-600">{{ __('baker_wages.none') }}</p>@endif
    @else
        <ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($people as $id => $p) @php $mine = $plan['people'][$id] ?? null; @endphp
                <li><a href="{{ route('panel.baker_wages.person', $p) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ $p->name }}</span>
                    <span class="block text-sm text-gray-600">@if (in_array($id, $hr, true)){{ __('baker_wages.hr.short') }}@else{{ __('baker_wages.counts', ['ready' => Display::number($mine['batches'] ?? 0)]) }}@if (($mine['sum'] ?? 0) > 0) · {{ Money::show($mine['sum']) }}@endif @endif</span></span>
                    <span class="shrink-0 text-right text-sm">@include('baker_wages::partials.owed', ['paisa' => $owed[$id] ?? 0])</span></a></li>
            @endforeach
        </ul>
    @endif
    @if ($manage)
        @if ($hrOn)
        <details class="card mb-4 max-w-3xl" @if ($errors->hasAny(['name', 'mobile', 'same_person'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('baker_wages.add.title') }}</summary>
            <form method="POST" action="{{ route('panel.baker_wages.add') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                <x-form.text name="name" :label="__('baker_wages.fields.name')" maxlength="100" required /><x-form.mobile name="mobile" :label="__('baker_wages.fields.mobile')" />
                @if ($errors->has('same_person'))<div class="sm:col-span-2"><p class="error">{{ $errors->first('same_person') }}</p><x-form.checkbox name="same_person" :label="__('baker_wages.add.same')" /></div>@endif
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div></form></details>
        @endif
        <details class="card mb-4 max-w-3xl" @if ($errors->has('since')) open @endif><summary class="cursor-pointer font-semibold">{{ __('baker_wages.since.title') }}@if ($since): {{ Display::date(\Illuminate\Support\Carbon::parse($since)) }}@endif</summary>
            <form method="POST" action="{{ route('panel.baker_wages.since') }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.date name="since" :label="__('baker_wages.fields.since')" :value="$since" /><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button><p class="help w-full">{{ __('baker_wages.since.help') }}</p></form></details>
    @endif
    @if ($pays->isNotEmpty())
        <section class="card max-w-3xl"><h2 class="font-semibold">{{ __('baker_wages.pays.last') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($pays as $p)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.baker_wages.person', $p->party_id) }}" class="hover:underline">{{ Display::date($p->paid_on) }} · {{ $p->party?->name }}@unless ($p->stands()) <span class="text-red-700">({{ __('baker_wages.undone') }})</span>@endunless</a><span @class(['tabular-nums', 'text-gray-400 line-through' => ! $p->stands()])>{{ Money::show($p->amount_paisa) }}</span></li>@endforeach</ul></section>
    @endif
    <p class="mt-4 max-w-3xl text-sm text-gray-600">{{ __('baker_wages.once') }}</p>
    @allowed('core.ledger.expense.create')<p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('baker_wages.other_costs') }} <a href="{{ route('panel.expenses.create') }}" class="underline">{{ __('baker_wages.other_costs_link') }}</a></p>@endallowed
</x-layouts.panel>
