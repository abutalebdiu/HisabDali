{{-- M50.02 The account of one flat (/panel/flat_charges/flat/...). Needs what ChargeController::flat gives. Added by hand (batch 31). --}}
@php
    use App\Modules\CoopSavings\Support\SheetList; use App\Modules\FlatCharges\Support\Charges; use App\Modules\FlatCharges\Support\Rates; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $name = fn (array $u) => $u['opening'] ? __('flat_charges.opening') : ($u['kind'] === Charges::EXTRA ? $u['title'] : Charges::kind($u['kind']).', '.Rates::month($u['day']));
    $title = __('flat_charges.flat.title', ['flat' => $flat->label()]);
@endphp
<x-layouts.panel :title="$title">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}</h1><p class="mt-1 text-sm text-gray-600">{{ $payer?->name }} @if ($may['flats'])<a href="{{ route('panel.flats.show', $flat) }}" class="underline">{{ __('flat_charges.to_flats') }}</a>@endif</p></div>
        @if ($may['record'] && $flat->isActive())<a href="{{ route('panel.flat_charges.take', $flat) }}" class="btn-primary">{{ __('flat_charges.buttons.take') }}</a>@endif</div>
    @include('flat_charges::partials.nav')
    @foreach (['plan', 'day', 'left', 'why', 'opening'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <div class="max-w-3xl space-y-4">
        <section class="card"><h2 class="font-semibold">{{ __('flat_charges.flat.rate') }}</h2>
            <p>{{ $rates['charge'] ? __('flat_charges.a_month', ['sum' => SheetList::sum((int) $rates['charge']->amount_paisa)]) : __('flat_charges.no_charge') }}@if ($rates['reserve']), {{ __('flat_charges.with_reserve', ['sum' => SheetList::sum((int) $rates['reserve']->amount_paisa)]) }}@endif</p>
            @if ($history->count() > 1)<ul class="mt-1 text-sm text-gray-600">@foreach ($history as $h)<li>{{ SheetList::sum((int) $h->amount_paisa) }}, {{ __('flat_charges.flat.from', ['date' => SheetList::date($h->starts_on->toDateString())]) }}@if ($h->ends_on) {{ __('flat_charges.flat.until', ['date' => SheetList::date($h->ends_on->toDateString())]) }}@endif</li>@endforeach</ul>@endif
            @if ($may['manage'] && $flat->isActive())<a href="{{ route('panel.flat_charges.rates') }}" class="mt-1 inline-block text-sm underline">{{ __('flat_charges.buttons.rates') }}</a>@endif</section>

        <section class="card"><h2 class="font-semibold">{{ __('flat_charges.flat.open') }}</h2>
            @if ($state['unpaid'] === [])<p class="mt-1 text-sm">@include('flat_charges::partials.state', ['state' => $state])</p>@else
                <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($state['unpaid'] as $u)
                    <li class="py-2"><div class="flex items-center justify-between gap-3"><span>{{ $name($u) }}</span><span class="tabular-nums">{{ SheetList::sum($u['left']) }}@if ($u['left'] < $u['amount']) <span class="text-gray-500">/ {{ SheetList::sum($u['amount']) }}</span>@endif</span></div>
                        @if ($may['manage'] && ! $u['opening'])<details class="mt-1"><summary class="cursor-pointer text-xs text-gray-700">{{ __('flat_charges.flat.let_off') }}</summary><form method="POST" action="{{ route('panel.flat_charges.let_off', $flat) }}" class="mt-2 space-y-2" novalidate>@csrf<input type="hidden" name="plan" value="{{ $u['plan'] }}"><input type="hidden" name="day" value="{{ $u['day'] }}"><p class="help">{{ __('flat_charges.flat.let_off_help') }}</p>
                            <div class="flex flex-wrap items-end gap-2"><div><label class="label" for="left_{{ $loop->index }}">{{ __('flat_charges.fields.left') }}</label><input id="left_{{ $loop->index }}" name="left" value="{{ Display::number(0) }}" inputmode="decimal" class="input w-28 text-right"></div><div class="min-w-0 flex-1"><label class="label" for="why_{{ $loop->index }}">{{ __('flat_charges.fields.why') }}</label><input id="why_{{ $loop->index }}" name="why" class="input" maxlength="200" required></div><button type="submit" class="btn-secondary">{{ __('flat_charges.flat.let_off') }}</button></div></form></details>@endif</li>
                @endforeach</ul>
                <p class="mt-2 flex justify-between border-t border-gray-200 pt-2 font-semibold"><span>{{ __('flat_charges.flat.total') }}</span><span class="tabular-nums">{{ SheetList::sum($state['owed']) }}</span></p>@endif
            <p class="help mt-2">{{ __('flat_charges.flat.stays') }}</p></section>

        <section class="card"><h2 class="font-semibold">{{ __('flat_charges.flat.came') }}</h2>
            @if ($receipts->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('flat_charges.flat.none_came') }}</p>@else<ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($receipts as $r)<li><a href="{{ route('panel.flat_charges.receipt', $r) }}" class="flex items-center justify-between gap-3 py-2 hover:bg-gray-50"><span>{{ Display::date($r->day) }} <span class="text-gray-600">{{ $r->party?->name }}</span></span><span @class(['tabular-nums', 'text-gray-500 line-through' => ! $r->stands()])>{{ SheetList::sum($r->paisa()) }}</span></a></li>@endforeach</ul>@endif</section>

        @if ($offs->isNotEmpty())<section class="card"><h2 class="font-semibold">{{ __('flat_charges.flat.offs') }}</h2><ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($offs as $o)
            <li class="py-2">{{ $o->title ?? $name(['opening' => false, 'kind' => $o->kind, 'day' => $o->day, 'title' => null]) }}: {{ $o->left > 0 ? __('flat_charges.flat.off_part', ['sum' => SheetList::sum($o->amount), 'left' => SheetList::sum($o->left)]) : __('flat_charges.flat.off_all', ['sum' => SheetList::sum($o->amount)]) }}. <span class="text-gray-600">{{ $o->why }}</span>
                @if ($may['manage'])<form method="POST" action="{{ route('panel.flat_charges.let_off.back', $flat) }}" class="inline">@csrf<input type="hidden" name="plan" value="{{ $o->plan }}"><input type="hidden" name="day" value="{{ $o->day }}"><button type="submit" class="text-xs text-red-700 underline">{{ __('flat_charges.flat.off_back') }}</button></form>@endif</li>
        @endforeach</ul></section>@endif

        @if ($may['manage'] && $flat->isActive())<details class="card" @if ($errors->has('opening')) open @endif><summary class="cursor-pointer text-sm">{{ __('flat_charges.flat.opening_title') }}</summary>
            @if ($history->isEmpty())<p class="help mt-2">{{ __('flat_charges.flat.opening_none') }}</p>@else<form method="POST" action="{{ route('panel.flat_charges.opening', $flat) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.number name="opening" :label="__('flat_charges.fields.opening')" :value="preg_replace('/\.00$/', '', Money::toTaka($opening))" :help="__('flat_charges.flat.opening_help')" /><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form>@endif</details>@endif
    </div>
</x-layouts.panel>
