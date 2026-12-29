{{-- M68.04 One event: costs by kind, teams, hired things, the list to buy, every entry (/panel/event_costs/events/{event}). No price and no profit here. Needs what EventCostController::event gives. Added by hand (batch 40). --}}
@php use App\Modules\EventCosts\Support\Costs; use App\Modules\Ledger\Support\Money; use App\Support\Display; $id = $booking->getKey(); @endphp
<x-layouts.panel :title="$booking->title.' · '.__('event_costs.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.event_costs.index') }}" class="btn-link !px-0">← {{ __('event_costs.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $booking->title }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $booking->code() }} · {{ Display::date($booking->event_on) }} · {{ $booking->whereLabel() }} · {{ __('event_costs.guests', ['n' => Display::number($booking->guests)]) }} · {{ $booking->stateLabel() }}</p>
    @foreach (['form', 'reason', 'state', 'team_id', 'agreed', 'back'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($record)<div class="mb-4 flex flex-wrap gap-2"><a href="{{ route('panel.event_costs.create', ['event' => $id]) }}" class="btn-primary">+ {{ __('event_costs.new') }}</a><a href="{{ route('panel.event_costs.buy', $id) }}" class="btn-secondary">{{ __('event_costs.buy.title') }}@if ($buy->n > 0) ({{ Display::number($buy->got) }}/{{ Display::number($buy->n) }})@endif</a><a href="{{ route('panel.event_costs.use', ['event' => $id]) }}" class="btn-secondary">{{ __('event_costs.use.title') }}</a></div>@endif
    <div class="max-w-3xl space-y-4">
        <section class="card"><h2 class="flex justify-between gap-3 font-semibold"><span>{{ __($own ? 'event_costs.own_total' : 'event_costs.total') }}</span><span class="tabular-nums">{{ Money::signed($sums['cost']) }}</span></h2>
            @if ($sums['cost'] !== 0)
                <ul class="mt-2 space-y-2 text-sm">@foreach (array_keys(Costs::KINDS) as $k)@continue($sums[$k] === 0) @php $part = $sums['cost'] > 0 ? round($sums[$k] * 100 / $sums['cost'], 1) : 0; @endphp<li><span class="flex justify-between gap-3"><span>{{ __('event_costs.kinds.'.$k) }} <span class="text-gray-500">{{ Display::number($part) }}%</span></span><span class="font-semibold tabular-nums">{{ Money::signed($sums[$k]) }}</span></span><span class="mt-1 block h-1.5 rounded bg-gray-100" aria-hidden="true"><span class="block h-1.5 rounded bg-emerald-500" style="width: {{ max(0, min(100, $part)) }}%"></span></span></li>@endforeach</ul>
                @if (! $own && $booking->guests > 0)<p class="mt-3 flex justify-between gap-3 border-t border-gray-100 pt-2 text-sm"><span>{{ __('event_costs.each_guest') }}</span><span class="font-semibold tabular-nums">{{ Money::show(intdiv($sums['cost'], $booking->guests)) }}</span></p>@endif
            @else<p class="mt-1 text-sm text-gray-600">{{ __('event_costs.none') }}</p>@endif
            @if ($agreed > 0)<p class="mt-2 flex justify-between gap-3 text-sm text-amber-900"><span>{{ __('event_costs.agreed') }}</span><span class="font-semibold tabular-nums">{{ Money::show($agreed) }}</span></p>@endif
            @if ($owed > 0)<p class="mt-2 flex justify-between gap-3 text-sm text-rose-700"><span>{{ __('event_costs.owed_then') }}</span><span class="font-semibold tabular-nums">{{ Money::show($owed) }}</span></p>@endif
        </section>

        @if (! $own)
            <section class="card" aria-labelledby="teams-title"><h2 id="teams-title" class="flex items-center justify-between gap-3 font-semibold"><span>{{ __('event_teams.title') }}</span><a href="{{ route('panel.event_teams.index') }}" class="btn-link !px-0 text-sm font-normal">{{ __('event_teams.all') }}</a></h2>
                @if ($jobs->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('event_teams.no_jobs') }}</p>@endif
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($jobs as $j)<li class="py-2.5">@include('event_teams::partials.job', ['job' => $j, 'other' => $twice[(string) $j->getKey()] ?? null])</li>@endforeach</ul>
                @if ($record)
                    @if ($teams === [])<p class="mt-2 text-sm"><a href="{{ route('panel.event_teams.create') }}" class="underline">{{ __('event_teams.first') }}</a></p>
                    @else<details class="mt-2" @if ($errors->hasAny(['team_id', 'agreed'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('event_teams.ask') }}</summary>
                        <form method="POST" action="{{ route('panel.event_teams.jobs.store') }}" class="mt-2 grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="event" value="{{ $id }}">
                            <x-form.select name="team_id" :label="__('event_teams.singular')" :options="$teams" /><x-form.text name="words" :label="__('event_teams.fields.words')" maxlength="120" /><x-form.number name="agreed" :label="__('event_teams.fields.agreed')" /><x-form.select name="state" :label="__('event_teams.fields.state')" :options="array_intersect_key(__('event_teams.states'), ['asked' => 1, 'sure' => 1])" value="asked" />
                            <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></div></form></details>@endif
                @endif
            </section>
        @endif

        @if ($hires->isNotEmpty())
            <section class="card" aria-labelledby="hires-title"><h2 id="hires-title" class="font-semibold">{{ __('event_costs.hire.title') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($hires as $h)<li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0"><span class="block break-words font-medium">{{ $h->label() }}</span>@if ($h->returned_at)<span class="text-emerald-800">{{ __('event_costs.hire.gone_back', ['day' => Display::date($h->returned_at->timezone('Asia/Dhaka'))]) }}</span>@elseif ($h->back_on)<span @class(['text-rose-700 font-medium' => $h->isLate($today), 'text-gray-600' => ! $h->isLate($today)])>{{ __('event_costs.hire.'.($h->isLate($today) ? 'late' : 'by'), ['day' => Display::date($h->back_on)]) }}</span>@endif</span>
                    @if ($record)<form method="POST" action="{{ route('panel.event_costs.hire', $h) }}" class="shrink-0">@csrf<button type="submit" name="back" value="{{ $h->returned_at ? 0 : 1 }}" class="{{ $h->returned_at ? 'btn-link' : 'btn-secondary' }}">{{ __('event_costs.hire.'.($h->returned_at ? 'not_back' : 'back')) }}</button></form>@endif</li>@endforeach</ul></section>
        @endif

        <section class="card" aria-labelledby="lines-title"><h2 id="lines-title" class="font-semibold">{{ __('event_costs.lines') }}</h2>
            @if ($lines->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('event_costs.none') }}</p>@endif
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($lines as $l)<li class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0"><span class="block break-words font-medium">@if ($l['url'])<a href="{{ $l['url'] }}" class="underline decoration-gray-300">{{ $l['said'] ?: $l['what'] }}</a>@else{{ $l['said'] ?: $l['what'] }}@endif</span><span class="text-gray-600">{{ implode(' · ', array_filter([Display::date(\Illuminate\Support\Carbon::parse($l['day'])), __('event_costs.kinds.'.$l['kind']), $l['party'], $l['number']])) }}</span>@if ($l['owed'] > 0) <span class="text-rose-700">· {{ __('event_costs.owed_then') }} {{ Money::show($l['owed']) }}</span>@endif</span>@if ($l['paisa'] !== null)<span class="shrink-0 font-semibold tabular-nums">{{ Money::signed($l['paisa']) }}</span>@endif</li>@endforeach</ul></section>

        @if (! $own && $accounts !== [])<details class="card text-sm"><summary class="cursor-pointer font-semibold">{{ __('event_costs.by_heading') }}</summary><ul class="mt-2 divide-y divide-gray-100">@foreach ($accounts as $a)<li class="flex justify-between gap-3 py-1.5"><span>{{ $a['name'] }}</span><span class="tabular-nums">{{ Money::signed($a['paisa']) }}</span></li>@endforeach</ul></details>@endif
        <p class="text-sm text-gray-600">{{ __('event_costs.where_from') }}</p>
    </div>
</x-layouts.panel>
