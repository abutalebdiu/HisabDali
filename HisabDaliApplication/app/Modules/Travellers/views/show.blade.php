{{-- M44.02 One traveller: last four signs, last days, papers for the journeys ahead, pictures in M34. Needs $traveller, $settings, $vaccineUntil, $today, $journeys, $open, $travels. Added by hand (batch 27). --}}
@php
    use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $day = fn (?string $d) => $d === null ? __('travellers.not_written') : ($d < $today ? __('travellers.ended', ['date' => Display::date(CarbonImmutable::parse($d))]) : __('travellers.until', ['date' => Display::date(CarbonImmutable::parse($d))]));
    $last = fn (string $k) => ($n = $traveller->getAttributes()[$k.'_last4'] ?? null) ? '•••• '.$n : __('travellers.not_written');
    $wipe = Access::allows('service.travel.traveller.manage') && Access::allows('service.travel.traveller.reveal');
@endphp
<x-layouts.panel :title="$traveller->displayName()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.travellers.index') }}" class="btn-link !px-0">← {{ __('travellers.back') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $traveller->displayName() }}</h1>
            <p class="text-gray-700">{{ $traveller->name }}@unless ($traveller->active) · {{ __('travellers.off_mark') }}@endunless</p>
            @if ($traveller->party)<p class="text-sm text-gray-600">{{ __('travellers.fields.party_id') }}: <a href="{{ route('panel.travellers.index', ['party' => $traveller->party_id]) }}" class="underline">{{ $traveller->party->name }}</a>@if ($traveller->relation) ({{ $traveller->relation }})@endif</p>@endif</div>
        <div class="flex flex-wrap gap-2">
            @allowed('service.travel.traveller.reveal')<a href="{{ route('panel.travellers.numbers', $traveller) }}" rel="nofollow" class="btn-secondary">{{ __('travellers.numbers.open') }}</a>@endallowed
            @allowed('service.travel.traveller.manage')<a href="{{ route('panel.travellers.edit', $traveller) }}" class="btn-primary">{{ __('ui.edit') }}</a>@endallowed
        </div>
    </div>
    @if ($traveller->cleared_at)<p class="mb-4 rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-700">{{ __('travellers.clear.cleared', ['date' => Display::date($traveller->cleared_at)]) }}</p>@endif
    <section class="card mb-4">
        <dl class="grid gap-3 text-sm sm:grid-cols-3">
            <div><dt class="text-gray-600">{{ __('travellers.fields.passport') }}</dt><dd class="font-medium">{{ $last('passport') }}<span class="block font-normal">{{ $day($traveller->passport_until?->toDateString()) }}</span></dd></div>
            <div><dt class="text-gray-600">{{ __('travellers.fields.visa') }}@if ($traveller->visa_country) ({{ $traveller->visa_country }})@endif</dt><dd class="font-medium">{{ $last('visa') }}<span class="block font-normal">{{ $day($traveller->visa_until?->toDateString()) }}</span></dd></div>
            <div><dt class="text-gray-600">{{ __('travellers.sections.vaccine') }}</dt><dd class="font-medium">{{ $day($vaccineUntil) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('travellers.fields.age') }}</dt><dd>{{ $traveller->ageText() }}</dd></div>
            <div><dt class="text-gray-600">{{ __('travellers.fields.nationality') }}</dt><dd>{{ $traveller->nationality }}</dd></div>
            <div><dt class="text-gray-600">{{ __('travellers.fields.mobile') }}</dt><dd>{{ $last('mobile') }}</dd></div>
            @if ($traveller->hajj_prereg_last4 || $traveller->hajj_tracking_last4)<div><dt class="text-gray-600">{{ __('travellers.sections.hajj') }}</dt><dd>{{ $last('hajj_prereg') }}@if ($traveller->hajj_tracking_last4), {{ $last('hajj_tracking') }}@endif</dd></div>@endif
            @if ($traveller->health_agreed_at)<div><dt class="text-gray-600">{{ __('travellers.sections.health') }}</dt><dd>{{ __('travellers.there') }}</dd></div>@endif
        </dl>
    </section>
    <section class="card mb-4"><h2 class="font-semibold">{{ __('travellers.journeys.title') }}</h2>
        @if ($journeys->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('travellers.journeys.none') }}</p>@endif
        @foreach ($journeys as $journey)
            <div class="mt-3 border-t border-gray-100 pt-3"><p class="font-medium">@allowed('service.travel.package.view')<a href="{{ route('panel.travel_packages.groups.show', $journey['group']) }}" class="text-emerald-800 hover:underline">{{ $journey['group']->label() }}</a>@else{{ $journey['group']->label() }}@endallowed</p>
                @if ($journey['papers'] === [])<p class="text-sm text-gray-600">{{ __('travellers.journeys.no_need') }}</p>@else @include('travellers::partials.papers', ['papers' => $journey['papers']]) @endif</div>
        @endforeach
        @if ($open !== [])
            <form method="GET" action="{{ route('panel.travellers.show', $traveller) }}" class="mt-4 flex flex-wrap items-end gap-2"><div class="grow sm:max-w-sm"><label for="group" class="label">{{ __('travellers.journeys.check') }}</label><select id="group" name="group" class="input">@foreach ($open as $id => $label)<option value="{{ $id }}" @selected(request('group') === $id)>{{ $label }}</option>@endforeach</select></div><button type="submit" class="btn-secondary">{{ __('travellers.journeys.look') }}</button></form>
        @endif
        <p class="help mt-3">{{ __('travellers.journeys.rule') }}</p>
    </section>
    <div class="mb-4 space-y-4">@include('documents::partials.attached', ['owner' => $traveller])</div>
    @if ($wipe)
        <details class="card"><summary class="cursor-pointer font-semibold text-red-700">{{ __('travellers.clear.title') }}</summary>
            <p class="mt-2 max-w-2xl text-sm text-gray-700">{{ __('travellers.clear.help') }}</p>
            @if ($travels)<p class="mt-2 text-sm text-amber-800">{{ __('travellers.clear.ahead') }}</p>
            @else
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <form method="POST" action="{{ route('panel.travellers.clear', $traveller) }}">@csrf<input type="hidden" name="why" value="asked"><button type="submit" class="btn-danger">{{ __('travellers.clear.button') }}</button></form>
                    <form method="POST" action="{{ route('panel.travellers.destroy', $traveller) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !text-red-700">{{ __('travellers.clear.delete') }}</button></form>
                </div>
                <p class="help">{{ __('travellers.clear.delete_help') }}</p>
            @endif
        </details>
    @endif
</x-layouts.panel>
