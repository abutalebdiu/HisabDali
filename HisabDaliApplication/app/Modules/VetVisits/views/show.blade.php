{{-- M78.02 One visit: the animals, what was found and advised, the bill, and the next step. Needs $visit, $money (figures or null), $mayUndo. Added by hand (batch 45). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $records = Access::allows('health.vet.visit.record'); $bills = $records && Access::allows('core.sales.sale.create'); $gone = $visit->bills->where('stands', false); $trim = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
    $hold = collect(['milk' => $visit->milk_days, 'meat' => $visit->meat_days, 'egg' => $visit->egg_days])->filter(); $state = $visit->state === 'here' && $visit->atFarm() ? __('vet_visits.here_farm') : __('vet_visits.states.'.$visit->state);
    $unbilled = $money === null && ! $visit->free && in_array($visit->state, ['here', 'done'], true);
@endphp
<x-layouts.panel :title="$visit->label()">
    <a href="{{ route('panel.vet_visits.index', ['day' => $visit->day->toDateString()]) }}" class="btn-link !px-0">← {{ __('vet_visits.title') }}</a>
    <div class="mb-4"><h1 class="text-xl font-semibold sm:text-2xl">{{ $visit->label() }} <span class="ml-1 rounded-full bg-gray-100 px-3 py-1 text-sm font-normal text-gray-700">{{ $state }}</span></h1>
        <p class="text-gray-700">{{ Display::date($visit->day) }} · {{ __('vet_visits.places.'.$visit->place) }}@if ($visit->km) · {{ __('vet_visits.fields.km') }}: {{ Display::number($trim($visit->km)) }}@endif</p>@if ($visit->cancel_why)<p class="text-sm text-gray-700">{{ __('vet_visits.fields.cancel_why') }}: {{ $visit->cancel_why }}</p>@endif</div>
    @if ($errors->any())<p class="mb-3 max-w-3xl text-sm text-red-700">{{ $errors->first() }}</p>@endif
    <section class="card mb-4 max-w-3xl"><p class="font-medium">{{ __('vet_visits.form.owner') }}: {{ $visit->party?->name }}@if ($visit->party?->village), {{ $visit->party->village }}@endif</p>
        <ul class="mt-2 divide-y divide-gray-100">@foreach ($visit->animals as $animal)<li class="flex flex-wrap justify-between gap-2 py-2">@allowed('health.vet.animal.view')<a href="{{ route('panel.vet_animals.show', $animal) }}" class="underline">{{ $animal->label() }}</a>@else<span>{{ $animal->label() }}</span>@endallowed<span class="text-sm text-gray-600">{{ collect([$animal->ageText(), $animal->pivot->weight_kg === null ? null : __('vet_visits.fields.weight').': '.Display::number($trim($animal->pivot->weight_kg)), $animal->pivot->temperature === null ? null : __('vet_visits.fields.temperature').': '.Display::number($trim($animal->pivot->temperature))])->filter()->implode(' · ') }}</span></li>@endforeach</ul></section>
    <section class="card mb-4 max-w-3xl"><div class="mb-2 flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('vet_visits.show.advice') }}</h2>@if ($records && $visit->state !== 'cancelled')<a href="{{ route('panel.vet_visits.edit', $visit) }}" class="btn-link">{{ __('ui.edit') }}</a>@endif</div>
        @php $words = array_filter(['says' => $visit->says, 'found' => $visit->found, 'treatment' => $visit->treatment], fn ($v) => filled($v)); @endphp
        @if ($words === [] && $visit->medicines->isEmpty() && $hold->isEmpty() && ! $visit->come_on)<p class="text-sm text-gray-600">{{ __('vet_visits.show.nothing') }}</p>@endif
        @foreach ($words as $key => $text)<div class="mb-2"><p class="text-sm text-gray-600">{{ __('vet_visits.fields.'.$key) }}</p><p class="whitespace-pre-line">{{ $text }}</p></div>@endforeach
        @if ($visit->medicines->isNotEmpty())<p class="text-sm text-gray-600">{{ __('vet_visits.fields.medicines') }}</p><ul class="mb-2 list-disc pl-5">@foreach ($visit->medicines as $m)<li>{{ collect([$m->name, $m->how_much, $m->how_often, $m->days === null ? null : __('vet_visits.paper.days', ['n' => Display::number($m->days)])])->filter()->implode(' · ') }}</li>@endforeach</ul>@endif
        @if ($hold->isNotEmpty())<p class="text-sm text-gray-600">{{ __('vet_visits.show.withhold') }}</p><ul class="mb-2 list-disc pl-5">@foreach ($hold as $kind => $n)<li>{{ __('vet_visits.kinds.'.$kind) }}: {{ __('vet_visits.show.until', ['n' => Display::number($n), 'day' => Display::date($visit->day->copy()->addDays($n))]) }}</li>@endforeach</ul>@endif
        @if ($visit->come_on)<p>{{ __('vet_visits.fields.come_on') }}: <span class="font-medium">{{ Display::date($visit->come_on) }}</span></p>@endif
        @if ($visit->vet_name)<p class="mt-2 text-sm text-gray-700">{{ __('vet_visits.fields.vet_name') }}: {{ $visit->vet_name }}</p>@endif
        @if ($visit->state !== 'cancelled')<p class="mt-3"><a href="{{ route('panel.vet_visits.paper', $visit) }}" class="btn-secondary">{{ __('vet_visits.show.paper') }}</a></p>@endif
    </section>
    @includeIf('vet_vaccines::partials.of_visit', ['visit' => $visit])
    @if ($money)
        <section class="card mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('vet_visits.nav.bills') }} {{ Display::digits($money['number']) }}</h2>
            <dl class="grid grid-cols-3 gap-3">@foreach (['total', 'paid', 'open'] as $k)<div><dt class="text-sm text-gray-600">{{ __('vet_visits.show.'.$k) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($money[$k]) }}</dd></div>@endforeach</dl>
            <p class="mt-3 flex flex-wrap gap-2">@if ($money['open'] > 0)@allowed('core.sales.collection.create')<a href="{{ route('panel.collections.create', ['party' => $visit->party_id]) }}" class="btn-primary">{{ __('vet_visits.show.collect') }}</a>@endallowed @endif @allowed('core.sales.sale.view')<a href="{{ route('panel.sales.memo', $money['voucher_id']) }}" class="btn-secondary">{{ __('vet_visits.show.memo') }}</a><a href="{{ route('panel.sales.show', $money['voucher_id']) }}" class="btn-link">{{ __('vet_visits.show.sale') }}</a>@endallowed</p></section>
    @elseif ($visit->free)<p class="card mb-4 max-w-3xl">{{ __('vet_visits.show.was_free') }}</p>@endif
    @foreach ($gone as $bill)<p class="mb-2 text-sm text-gray-600">{{ __('vet_visits.show.old_bill', ['no' => Display::digits((string) $bill->voucher?->number)]) }}</p>@endforeach
    @if ($records)
    <div class="mb-4 flex max-w-3xl flex-wrap gap-2">
        @if ($visit->state === 'booked')<form method="POST" action="{{ route('panel.vet_visits.step', $visit) }}">@csrf<input type="hidden" name="to" value="here"><button type="submit" class="btn-primary">{{ __($visit->atFarm() ? 'vet_visits.show.start' : 'vet_visits.show.arrive') }}</button></form>@endif
        @if ($unbilled && $bills)<a href="{{ route('panel.vet_visits.bill', $visit) }}" class="btn-primary">{{ __('vet_visits.show.bill') }}</a>@endif
        @if ($visit->state === 'here')<form method="POST" action="{{ route('panel.vet_visits.step', $visit) }}">@csrf<input type="hidden" name="to" value="done"><button type="submit" class="btn-secondary">{{ __('vet_visits.show.done') }}</button></form>@endif
        @if ($unbilled)<form method="POST" action="{{ route('panel.vet_visits.free', $visit) }}">@csrf<button type="submit" class="btn-secondary" title="{{ __('vet_visits.show.free_help') }}">{{ __('vet_visits.show.free') }}</button></form>@endif
        @if ($visit->state === 'done' && $money === null)<form method="POST" action="{{ route('panel.vet_visits.step', $visit) }}">@csrf<input type="hidden" name="to" value="here"><button type="submit" class="btn-link">{{ __('vet_visits.show.reopen') }}</button></form>@endif
    </div>
    @if ($mayUndo && $money === null && $visit->state !== 'cancelled')<details class="max-w-3xl"><summary class="cursor-pointer text-sm text-gray-700">{{ __('vet_visits.show.cancel') }}</summary><form method="POST" action="{{ route('panel.vet_visits.cancel', $visit) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="cancel_why" :label="__('vet_visits.fields.cancel_why')" maxlength="200" /><button type="submit" class="btn-danger">{{ __('vet_visits.show.cancel_save') }}</button></form></details>@endif
    @endif
    @if ($visit->creator)<p class="mt-4 text-sm text-gray-500">{{ __('vet_visits.show.by', ['name' => $visit->creator->name]) }}</p>@endif
</x-layouts.panel>
