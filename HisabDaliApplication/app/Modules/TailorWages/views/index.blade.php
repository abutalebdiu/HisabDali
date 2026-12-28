{{-- M62.04 Tailors: in hand, ready and not reckoned, owed (/panel/tailor_wages). Needs what TailorWageController::index gives. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $hrOn = \App\Modules\TailorWages\Support\WagePeople::hrOn(\App\Support\Access\CurrentBusiness::get()); $ready = array_sum(array_map(fn ($p) => $p['hr'] ? 0 : count($p['lines']) - $p['unrated'], $plan['people'])); @endphp
<x-layouts.panel :title="__('tailor_wages.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('tailor_wages.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('tailor_wages.intro') }}</p>
    @include('tailor_wages::partials.nav', ['at' => 'index'])
    @if ($manage)
        <div class="mb-4 flex flex-wrap gap-2">@if ($hrOn)<a href="{{ route('panel.tailor_wages.reckon') }}" class="btn-primary">{{ __('tailor_wages.buttons.reckon') }}@if ($ready > 0) ({{ Display::number($ready) }})@endif</a>@endif<a href="{{ route('panel.tailor_wages.pay') }}" class="btn-secondary">{{ __('tailor_wages.buttons.pay') }}</a></div>
        @includeWhen($hrOn, 'tailor_wages::partials.whose', ['names' => $plan['names'], 'nobody' => $plan['nobody'], 'people' => $people->map(fn ($p) => $p->name)->all()])
    @endif
    @if ($people->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('tailor_wages.none') }}</p>
    @else
        <ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($people as $id => $p) @php $mine = $plan['people'][$id] ?? null; @endphp
                <li><a href="{{ route('panel.tailor_wages.person', $p) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ $p->name }}</span>
                    <span class="block text-sm text-gray-600">@if (in_array($id, $hr, true)){{ __('tailor_wages.hr.short') }}@else{{ __('tailor_wages.counts', ['hand' => Display::number($hand[$id] ?? 0), 'ready' => Display::number(count($mine['lines'] ?? []))]) }}@if (($mine['sum'] ?? 0) > 0) · {{ Money::show($mine['sum']) }}@endif @endif</span></span>
                    <span class="shrink-0 text-right text-sm">@include('tailor_wages::partials.owed', ['paisa' => $owed[$id] ?? 0])</span></a></li>
            @endforeach
        </ul>
    @endif
    @if ($manage)
        @if ($hrOn)
        <details class="card mb-4 max-w-3xl" @if ($errors->hasAny(['name', 'mobile', 'same_person'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('tailor_wages.add.title') }}</summary>
            <form method="POST" action="{{ route('panel.tailor_wages.add') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                <x-form.text name="name" :label="__('tailor_wages.fields.name')" maxlength="100" required /><x-form.mobile name="mobile" :label="__('tailor_wages.fields.mobile')" />
                @if ($errors->has('same_person'))<div class="sm:col-span-2"><p class="error">{{ $errors->first('same_person') }}</p><x-form.checkbox name="same_person" :label="__('tailor_wages.add.same')" /></div>@endif
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div></form></details>
        @endif
        <details class="card mb-4 max-w-3xl" @if ($errors->has('since')) open @endif><summary class="cursor-pointer font-semibold">{{ __('tailor_wages.since.title') }}@if ($since): {{ Display::date(\Illuminate\Support\Carbon::parse($since)) }}@endif</summary>
            <form method="POST" action="{{ route('panel.tailor_wages.since') }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.date name="since" :label="__('tailor_wages.fields.since')" :value="$since" /><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button><p class="help w-full">{{ __('tailor_wages.since.help') }}</p></form></details>
    @endif
    @if ($pays->isNotEmpty())
        <section class="card max-w-3xl"><h2 class="font-semibold">{{ __('tailor_wages.pays.last') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($pays as $p)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.tailor_wages.person', $p->party_id) }}" class="hover:underline">{{ Display::date($p->paid_on) }} · {{ $p->party?->name }}@unless ($p->stands()) <span class="text-red-700">({{ __('tailor_wages.undone') }})</span>@endunless</a><span @class(['tabular-nums', 'text-gray-400 line-through' => ! $p->stands()])>{{ Money::show($p->amount_paisa) }}</span></li>@endforeach</ul></section>
    @endif
    <p class="mt-4 max-w-3xl text-sm text-gray-600">{{ __('tailor_wages.once') }}</p>
</x-layouts.panel>
