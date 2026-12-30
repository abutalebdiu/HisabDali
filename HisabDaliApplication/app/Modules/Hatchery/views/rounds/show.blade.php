{{--
    M85.05 One round: the fish, the injection, what was used and from whom,
    spawn and fry, sales, own ponds, its money, finishing. Needs $run, $lots,
    $sums, $money (null without the right), $sales, $cycles, $ponds, $today,
    $formKey, $mayRecord, $mayUndo. Added by hand (batch 47).
--}}
@php
    use App\Modules\Hatchery\Models\HatchRun; use App\Modules\Hatchery\Support\HatchWords; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $open = $run->state !== HatchRun::CANCELLED;
    $facts = array_filter([
        'brood' => implode(' · ', array_filter([$run->brood ? $run->brood->species : null, $run->females || $run->males ? HatchWords::heads(['females' => (int) $run->females, 'males' => (int) $run->males]) : null, $run->brood_kg !== null ? __('hatchery.n_kg', ['n' => Display::quantity($run->brood_kg)]) : null])),
        'work' => implode(' · ', array_filter([$run->injection, $run->by_whom, $run->spot(), $run->hours !== null ? __('hatchery.hours_of', ['n' => Display::quantity($run->hours)]) : null, $run->eggs_gram ? __('hatchery.eggs_of', ['qty' => HatchWords::qty($run->eggs_gram, 'gram')]) : null])),
    ]);
@endphp
<x-layouts.panel :title="__('hatchery.round').': '.$run->species">
    <a href="{{ route('panel.hatchery.rounds.index') }}" class="btn-link !px-0">← {{ __('hatchery.rounds') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $run->species }} · {{ Display::date($run->day) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::digits((string) $run->operation?->code), __('hatchery.states.'.$run->state), $run->state === HatchRun::DONE ? __('hatchery.finished', ['day' => Display::date($run->finished_on)]) : null, $run->state === HatchRun::DONE ? $run->finish_note : null])) }}</p>
    @if (! $open)<p class="card mb-4 max-w-3xl text-sm text-red-700" role="status">{{ __('hatchery.why_cancelled', ['reason' => $run->finish_note]) }}</p>@endif

    <section class="card mb-4 max-w-3xl space-y-2 text-sm">
        @foreach ($facts as $k => $words)<p><span class="text-gray-600">{{ __('hatchery.parts.'.$k) }}:</span> {{ $words }}</p>@endforeach
        @if ($run->note)<p>{{ $run->note }}</p>@endif
        @if ($open && $mayRecord)<p><a class="btn-secondary" href="{{ route('panel.hatchery.rounds.edit', $run) }}">{{ __('hatchery.edit_round') }}</a></p>@endif
    </section>

    <section class="card mb-4 max-w-3xl" aria-label="{{ __('hatchery.parts.out') }}"><h2 class="font-semibold">{{ __('hatchery.parts.out') }}</h2>
        @if ($lots->isEmpty())<p class="my-2 text-sm text-gray-600">{{ __('hatchery.nothing_out') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($lots as $lot)
            @php $s = $sums[(string) $lot->getKey()] ?? []; @endphp
            <li><a href="{{ route('panel.hatchery.lots.show', $lot) }}" class="flex items-start justify-between gap-3 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="font-medium">{{ HatchWords::lot($lot) }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($lot->day), $lot->spot(), $lot->fromLot ? __('hatchery.from_spawn', ['day' => Display::date($lot->fromLot->day)]) : null])) }}</span></span>
                <span class="shrink-0 text-right text-sm">@if (! isset($s['made']))<span class="text-amber-800">{{ __('hatchery.nursing') }}</span>@else<span class="block">{{ __('hatchery.made') }} {{ HatchWords::left($lot, $s['made']) }}</span><span class="block font-semibold">{{ __('hatchery.left') }} {{ HatchWords::left($lot, array_sum($s)) }}</span>@endif</span></a></li>
        @endforeach</ul>@endif
        @if ($open && $mayRecord)
            <details class="mt-2" @if ($lots->isEmpty() || $errors->hasAny(['qty', 'unit', 'size', 'per_kg'])) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __('hatchery.parts.came_out') }}</summary>
                <form method="POST" action="{{ route('panel.hatchery.rounds.lot', $run) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $formKey }}">
                    <x-form.number name="qty" :label="__('hatchery.fields.qty')" :decimals="3" class="text-lg" required />
                    @include('dairy_cows::partials.radios', ['name' => 'unit', 'label' => __('hatchery.fields.unit'), 'options' => ['gram' => __('hatchery.stages.spawn').', '.__('hatchery.units.gram'), 'kg' => __('hatchery.stages.spawn').', '.__('hatchery.units.kg'), 'piece' => __('hatchery.stages.fry').', '.__('hatchery.units.piece'), 'thousand' => __('hatchery.stages.fry').', '.__('hatchery.units.thousand')], 'value' => 'gram', 'required' => true])
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('hatchery.fields.day')" :value="$today" :min="$run->day->toDateString()" :max="$today" required /><x-form.text name="size" :label="__('hatchery.fields.size')" maxlength="60" :help="__('hatchery.help.size')" />@include('hatchery::partials.place', ['ponds' => $ponds, 'unit' => $run->livestock_unit_id, 'place' => $run->place])</div>
                    <button type="submit" class="btn-primary">{{ __('hatchery.save') }}</button></form></details>
        @endif
    </section>

    <section class="card mb-4 max-w-3xl" aria-label="{{ __('hatchery.parts.used') }}"><h2 class="font-semibold">{{ __('hatchery.parts.used') }}</h2><p class="help">{{ __('hatchery.help.from_whom') }}</p>
        @if ($run->costs->isEmpty())<p class="my-2 text-sm text-gray-600">{{ __('hatchery.nothing_used') }}</p>@else @include('hatchery::partials.costs', ['costs' => $run->costs, 'money' => $money !== null, 'mayUndo' => $mayUndo])@endif
        @if ($open && $mayRecord)<p class="mt-2"><a class="btn-secondary" href="{{ route('panel.hatchery.costs.create', ['on' => 'round', 'of' => $run]) }}">{{ __('hatchery.add_cost') }}</a></p>@endif
    </section>

    @if ($sales->isNotEmpty())
        <section class="card mb-4 max-w-3xl" aria-label="{{ __('hatchery.parts.sold') }}"><h2 class="font-semibold">{{ __('hatchery.parts.sold') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($sales as $l)
            <li><a class="flex justify-between gap-3 py-2 hover:bg-gray-50" href="{{ route('panel.hatchery.sales.show', $l->hatch_sale_id) }}"><span>{{ Display::date($l->sale->day) }} · {{ $l->sale->party?->name ?? __('hatchery.walk_in') }}<span class="block text-gray-600">{{ HatchWords::lot($l->lot) }} {{ HatchWords::said($l) }}</span></span><span class="shrink-0 font-semibold">{{ Money::show($l->amount_paisa) }}</span></a></li>
        @endforeach</ul></section>
    @endif
    @if ($cycles->isNotEmpty())
        <section class="card mb-4 max-w-3xl" aria-label="{{ __('hatchery.parts.ponds') }}"><h2 class="font-semibold">{{ __('hatchery.parts.ponds') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($cycles as $m)@include('hatchery::lots._pond', ['m' => $m, 'money' => $money !== null])@endforeach</ul></section>
    @endif
    @if ($money !== null)
        <dl class="mb-2 grid max-w-3xl grid-cols-2 gap-2">@foreach (['cost', 'income'] as $k)<div class="card !p-3"><dt class="text-sm text-gray-600">{{ __('hatchery.'.$k) }}</dt><dd class="text-lg font-semibold">{{ Money::signed($money[$k]) }}</dd></div>@endforeach</dl><p class="help mb-4 max-w-3xl">{{ __('hatchery.help.no_profit') }}</p>
    @endif

    @if ($run->isRunning() && $mayRecord)
        <details class="card mb-4 max-w-3xl" @if ($errors->hasAny(['finished_on', 'finish_note'])) open @endif><summary class="cursor-pointer font-medium">{{ __('hatchery.parts.finish') }}</summary>
            <form method="POST" action="{{ route('panel.hatchery.rounds.finish', $run) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.date name="finished_on" :label="__('hatchery.fields.finished_on')" :value="$today" :min="$run->day->toDateString()" :max="$today" required /><x-form.text name="finish_note" :label="__('hatchery.fields.finish_note')" maxlength="200" :help="__($lots->isEmpty() ? 'hatchery.help.finish_nothing' : 'hatchery.help.finish')" />
                <button type="submit" class="btn-primary">{{ __('hatchery.finish') }}</button></form></details>
    @elseif ($run->state === HatchRun::DONE && $mayRecord)
        <form method="POST" action="{{ route('panel.hatchery.rounds.reopen', $run) }}" class="mb-4">@csrf<button type="submit" class="btn-secondary">{{ __('hatchery.reopen') }}</button></form>
    @endif
    @if ($run->isRunning() && $mayUndo && $lots->isEmpty() && $run->costs->every(fn ($c) => $c->isUndone()))<div class="max-w-3xl">@include('hatchery::partials.undo', ['url' => route('panel.hatchery.rounds.cancel', $run), 'id' => 'round', 'word' => __('hatchery.cancel'), 'help' => __('hatchery.help.cancel')])</div>@endif
</x-layouts.panel>
