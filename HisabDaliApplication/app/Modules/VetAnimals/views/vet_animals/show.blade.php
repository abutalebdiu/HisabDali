{{-- M78.01 The page of an animal: facts, visits with their bills, vaccines (M78.03), dead or sold. Needs $animal, $visits, $money, $others. Written by hand (batch 45). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $facts = array_filter(['breed' => $animal->breed, 'sex' => $animal->sex === null ? null : __('vet_animals.options.sex.'.$animal->sex), 'age' => $animal->ageText(), 'born_on' => $animal->born_on && ! $animal->born_about ? Display::date($animal->born_on) : null, 'tag' => $animal->tag, 'colour' => $animal->colour, 'note' => $animal->note], fn ($v) => filled($v));
@endphp
<x-layouts.panel :title="$animal->label()">
    <a href="{{ route('panel.vet_animals.index') }}" class="btn-link !px-0">← {{ __('vet_animals.title') }}</a>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $animal->label() }}</h1><p class="text-gray-700">{{ __('vet_animals.fields.party_id') }}: {{ $animal->party?->name }}@if ($animal->party?->village), {{ $animal->party->village }}@endif</p>
            @unless ($animal->isHere())<p class="mt-1 text-sm text-amber-800">{{ __('vet_animals.states.'.$animal->state) }}@if ($animal->state_on), {{ Display::date($animal->state_on) }}@endif</p>@endunless</div>
        <div class="flex flex-wrap gap-2">
            @if ($animal->isHere())@allowed('health.vet.visit.record')<a href="{{ route('panel.vet_visits.create', ['owner' => $animal->party_id, 'animal' => $animal->getKey()]) }}" class="btn-primary">+ {{ __('vet_animals.page.visit') }}</a>@endallowed @endif
            @allowed('health.vet.animal.manage')<a href="{{ route('panel.vet_animals.edit', $animal) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endallowed
        </div>
    </div>
    <section class="card mb-4 max-w-3xl">
        @if ($facts === [])<p class="text-sm text-gray-600">{{ __('vet_animals.page.nothing_known') }}</p>@else<dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">@foreach ($facts as $key => $value)<div><dt class="text-sm text-gray-600">{{ __('vet_animals.fields.'.$key) }}</dt><dd class="font-medium">{{ $value }}</dd></div>@endforeach</dl>@endif
        @if (Access::allows('core.party.party.view'))<p class="mt-3"><a href="{{ route('panel.parties.show', $animal->party_id) }}" class="btn-link !px-0">{{ __('vet_animals.page.owner') }}</a></p>@endif
    </section>
    @allowed('health.vet.visit.view')
    <section class="card mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('vet_animals.page.visits') }}</h2>
        @if ($visits->isEmpty())<p class="text-sm text-gray-600">{{ __('vet_animals.page.no_visits') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($visits as $visit)@php $sum = $money[(string) $visit->getKey()] ?? null; @endphp<li><a href="{{ route('panel.vet_visits.show', $visit) }}" class="flex justify-between gap-3 py-2 hover:bg-gray-50"><span><span class="block">{{ Display::date($visit->day) }} · {{ __('vet_visits.places.'.$visit->place) }}</span><span class="block text-sm text-gray-600">{{ $visit->label() }}@if ($visit->treatment || $visit->found) · {{ \Illuminate\Support\Str::limit($visit->treatment ?: $visit->found, 70) }}@endif</span></span><span class="shrink-0 text-right text-sm">@if ($sum)<span class="block font-medium">{{ Money::show($sum['total']) }}</span>@if ($sum['open'] > 0)<span class="block text-amber-800">{{ __('vet_animals.page.owed', ['sum' => Money::show($sum['open'])]) }}</span>@endif @else{{ $visit->free ? __('vet_visits.day.free') : __('vet_visits.states.'.$visit->state) }}@endif</span></a></li>@endforeach</ul>@endif
    </section>
    @endallowed
    @includeIf('vet_vaccines::partials.of_animal', ['animal' => $animal])
    @if ($others->isNotEmpty())<section class="card mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('vet_animals.page.others') }}</h2><ul class="flex flex-wrap gap-2">@foreach ($others as $one)<li><a href="{{ route('panel.vet_animals.show', $one) }}" class="block rounded-full border border-gray-200 px-4 py-2 text-sm">{{ $one->label() }}</a></li>@endforeach</ul></section>@endif
    @allowed('health.vet.animal.manage')
    <section class="max-w-3xl">
        @if ($animal->isHere())
            <details class="card" @if ($errors->hasAny(['state', 'state_on'])) open @endif><summary class="cursor-pointer text-sm text-gray-700">{{ __('vet_animals.page.move') }}</summary>
                <form method="POST" action="{{ route('panel.vet_animals.state', $animal) }}" class="mt-3 grid items-end gap-3 sm:grid-cols-3" novalidate>@csrf<x-form.select name="state" :label="__('vet_animals.fields.state')" :options="array_diff_key(__('vet_animals.states'), ['here' => 1])" required /><x-form.date name="state_on" :label="__('vet_animals.fields.state_on')" :value="now('Asia/Dhaka')->toDateString()" /><button type="submit" class="btn-secondary">{{ __('vet_animals.page.move_save') }}</button></form></details>
        @else
            <form method="POST" action="{{ route('panel.vet_animals.state', $animal) }}">@csrf<input type="hidden" name="state" value="here"><button type="submit" class="btn-secondary">{{ __('vet_animals.page.back') }}</button></form>
        @endif
    </section>
    @endallowed
</x-layouts.panel>
