{{-- M85.05 One lot of spawn or fry: what is left, into a nursery, counted, died, given; every move. Needs $lot, $left, $sums, $ponds, $today, $formKey, $mayRecord, $maySell, $mayUndo. Added by hand (batch 47). --}}
@php
    use App\Modules\Hatchery\Support\HatchWords; use App\Support\Display;
    $spawn = $lot->isSpawn(); $counted = isset($sums['made']); $nurse = $errors->getBag('nurse'); $move = $errors->getBag('move'); $first = $lot->day->toDateString();
    $units = $spawn ? ['gram' => __('hatchery.units.gram'), 'kg' => __('hatchery.units.kg')] : ['piece' => __('hatchery.units.piece'), 'thousand' => __('hatchery.units.thousand')];
@endphp
<x-layouts.panel :title="HatchWords::lot($lot)">
    <a href="{{ route('panel.hatchery.rounds.show', $lot->hatch_run_id) }}" class="btn-link !px-0">← {{ __('hatchery.round') }} {{ Display::digits((string) $lot->run?->operation?->code) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ HatchWords::lot($lot) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($lot->day), $lot->spot(), $lot->fromLot ? __('hatchery.from_spawn', ['day' => Display::date($lot->fromLot->day)]) : null, $lot->per_kg ? __('hatchery.fields.per_kg').' '.Display::number($lot->per_kg) : null, $lot->note])) }}</p>
    @if ($lot->isUndone())<p class="card mb-4 max-w-3xl text-sm text-red-700" role="status">{{ __('hatchery.why_undone', ['reason' => $lot->undo_reason]) }}</p>
    @else
        <div class="card mb-4 max-w-3xl"><p class="text-sm text-gray-600">{{ $counted ? __('hatchery.left') : __('hatchery.nursing') }}</p>@if ($counted)<p class="text-2xl font-semibold">{{ HatchWords::left($lot, $left) }}</p>@else<p class="text-lg font-semibold">{{ __('hatchery.n_days', ['n' => Display::number((int) $lot->day->diffInDays(\Carbon\CarbonImmutable::parse($today), true))]) }}</p>@endif
            @if ($maySell && $left > 0)<p class="mt-2"><a class="btn-primary" href="{{ route('panel.hatchery.sales.create', ['lot' => $lot->getKey()]) }}">{{ __('hatchery.sell_this') }}</a></p>@endif</div>
    @endif

    @if ($mayRecord && (! $spawn || $left > 0))
        @php $open = $nurse->any() || (! $spawn && ! $counted); @endphp
        <details class="card mb-4 max-w-3xl" @if ($open) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __($spawn ? 'hatchery.parts.nurse' : 'hatchery.parts.counted') }}</summary>
            @foreach ($nurse->all() as $message)<p class="error" role="alert">{{ $message }}</p>@endforeach
            <form method="POST" action="{{ route($spawn ? 'panel.hatchery.lots.nurse' : 'panel.hatchery.lots.counted', $lot) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $formKey }}">
                @if ($spawn)
                    <div class="grid grid-cols-2 gap-3"><x-form.number name="qty" id="nurse_qty" :label="__('hatchery.fields.qty')" :decimals="3" class="text-lg" required /><x-form.select name="unit" id="nurse_unit" :label="__('hatchery.fields.unit')" :options="$units" value="gram" required /></div>
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="day" id="nurse_day" :label="__('hatchery.fields.day')" :value="$today" :min="$first" :max="$today" required />@include('hatchery::partials.place', ['ponds' => $ponds, 'unit' => null, 'place' => null])</div><p class="help">{{ __('hatchery.help.nurse') }}</p>
                @else
                    <x-form.date name="day" id="nurse_day" :label="__('hatchery.fields.counted_on')" :value="$today" :min="$first" :max="$today" required />
                @endif
                <div class="grid grid-cols-2 gap-3"><x-form.number name="pieces" :label="__('hatchery.fields.pieces')" :decimals="0" class="text-lg" />@if ($spawn)<x-form.date name="counted_on" :label="__('hatchery.fields.counted_on')" :min="$first" :max="$today" />@endif
                    <x-form.number name="kg" :label="__('hatchery.fields.kg')" :decimals="3" /><x-form.number name="per_kg" :label="__('hatchery.fields.per_kg')" :value="$lot->per_kg" :decimals="0" :help="__('hatchery.help.per_kg')" /></div>
                <x-form.text name="size" :label="__('hatchery.fields.size')" :value="$lot->size" maxlength="60" :help="__('hatchery.help.size')" />@if (! $spawn && $counted)<p class="help">{{ __('hatchery.help.more_fry') }}</p>@endif
                <button type="submit" class="btn-primary">{{ __('hatchery.save') }}</button></form></details>
    @endif
    @if ($mayRecord && $counted)
        <details class="card mb-4 max-w-3xl" @if ($move->any()) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __('hatchery.parts.write') }}</summary>
            @foreach ($move->all() as $message)<p class="error" role="alert">{{ $message }}</p>@endforeach
            <form method="POST" action="{{ route('panel.hatchery.lots.move', $lot) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $formKey }}">
                @include('dairy_cows::partials.radios', ['name' => 'kind', 'label' => __('hatchery.fields.kind'), 'options' => ['dead' => __('hatchery.moves.dead'), 'given' => __('hatchery.moves.given'), 'count' => __('hatchery.moves.count')], 'value' => 'dead', 'required' => true])
                <div class="grid grid-cols-2 gap-3"><x-form.number name="qty" id="move_qty" :label="__('hatchery.fields.qty')" :decimals="3" class="text-lg" required /><x-form.select name="unit" id="move_unit" :label="__('hatchery.fields.unit')" :options="$units" :value="$spawn ? 'gram' : 'piece'" required /></div><p class="help">{{ __('hatchery.moves.count') }}: {{ __('hatchery.help.count') }}</p>
                <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="day" id="move_day" :label="__('hatchery.fields.day')" :value="$today" :min="$first" :max="$today" required /><x-form.text name="note" :label="__('hatchery.fields.note')" maxlength="200" /></div>
                <button type="submit" class="btn-primary">{{ __('hatchery.save') }}</button></form></details>
    @endif

    <section class="card mb-4 max-w-3xl" aria-label="{{ __('hatchery.parts.history') }}"><h2 class="font-semibold">{{ __('hatchery.parts.history') }}</h2><ul class="divide-y divide-gray-100 text-sm">
        @foreach ($lot->moves as $m)
            @if ($m->kind === 'own_pond' && ! $m->isUndone())@include('hatchery::lots._pond', ['m' => $m, 'money' => false])@continue @endif
            <li @class(['py-2', 'text-gray-500' => $m->isUndone()])><div class="flex justify-between gap-3"><span>{{ Display::date($m->day) }} · {{ $m->kind === 'made' && ! $spawn ? __('hatchery.made_fry') : __('hatchery.moves.'.$m->kind) }}
                @if ($m->kind === 'sold' && $maySell && $m->saleLine)<a class="btn-link !px-0" href="{{ route('panel.hatchery.sales.show', $m->saleLine->hatch_sale_id) }}">{{ $m->saleLine->sale?->party?->name ?? __('hatchery.walk_in') }}</a>@endif
                @if ($m->kind === 'nursed' && $m->toLot && ! $m->isUndone())<a class="btn-link !px-0" href="{{ route('panel.hatchery.lots.show', $m->to_lot_id) }}">{{ __('hatchery.stages.fry') }}</a>@endif
                @if ($m->note)<span class="block text-gray-600">{{ $m->note }}</span>@endif @if ($m->isUndone())<span class="block">{{ __('hatchery.why_undone', ['reason' => $m->undo_reason]) }}</span>@endif</span>
                <span @class(['shrink-0 font-semibold', 'line-through' => $m->isUndone()])>{{ $m->qty > 0 ? '+' : '' }}{{ HatchWords::left($lot, $m->qty) }}</span></div>
                @if ($mayUndo && ! $m->isUndone() && (in_array($m->kind, ['dead', 'given', 'count'], true) || ($m->kind === 'made' && ($lot->from_lot_id || $m->form_key !== $lot->form_key))))@include('hatchery::partials.undo', ['url' => route('panel.hatchery.lots.undo_move', $m), 'id' => $m->getKey(), 'word' => __('hatchery.undo'), 'help' => null])@endif</li>
        @endforeach
    </ul></section>
    @if ($mayUndo && array_diff_key($sums, ['made' => 1]) === [])<div class="max-w-3xl">@include('hatchery::partials.undo', ['url' => route('panel.hatchery.lots.undo', $lot), 'id' => 'lot', 'word' => __('hatchery.undo_lot'), 'help' => __('hatchery.help.undo_lot')])</div>@endif
</x-layouts.panel>
