{{-- M68.04 One team at an event: agreed, state, bill. Needs $job (with team.party, voucher, booking), $other (title of another event that day, or null). Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; $billed = $job->isBilled(); $id = $job->getKey(); @endphp
<div class="flex items-start justify-between gap-3"><span class="min-w-0"><a href="{{ route('panel.event_teams.show', $job->team_id) }}" class="font-medium underline decoration-gray-300">{{ $job->team->party?->name }}</a> <span class="text-gray-600">{{ $job->team->tradeLabel() }}@if ($job->words) · {{ $job->words }}@endif</span>
    <span class="block text-gray-600">{{ __('event_teams.states.'.$job->state) }}@if ($job->agreed_paisa !== null) · {{ __('event_teams.fields.agreed') }} {{ Money::show($job->agreed_paisa) }}@endif</span>
    @if ($other)<span class="block text-amber-900">{{ __('event_teams.twice', ['name' => $job->team->party?->name, 'other' => $other]) }}</span>@endif</span>
    @if ($billed)<a href="{{ route('panel.event_costs.show', $job->voucher_id) }}" class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Money::show((int) $job->voucher->total_paisa) }}</span><span class="text-xs text-gray-600 underline">{{ $job->voucher->number }}</span></a>
    @elseif ($job->state !== 'off' && Access::allows('service.events.cost.record'))<a href="{{ route('panel.event_teams.bill', $job) }}" class="btn-secondary shrink-0">{{ __('event_teams.bill.write') }}</a>@endif</div>
@if (! $billed && Access::allows('service.events.cost.record'))
    <details class="mt-1"><summary class="cursor-pointer text-xs text-emerald-700">{{ __('ui.edit') }}</summary>
        <form method="POST" action="{{ route('panel.event_teams.jobs.update', $job) }}" class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4" novalidate>@csrf
            <div class="col-span-2"><label class="label" for="w_{{ $id }}">{{ __('event_teams.fields.words') }}</label><input type="text" id="w_{{ $id }}" name="words" value="{{ $job->words }}" maxlength="120" class="input"></div>
            <div><label class="label" for="a_{{ $id }}">{{ __('event_teams.fields.agreed') }}</label><input type="text" inputmode="decimal" id="a_{{ $id }}" name="agreed" value="{{ $job->agreed_paisa === null ? '' : Money::toTaka($job->agreed_paisa) }}" class="input"></div>
            <div><label class="label" for="s_{{ $id }}">{{ __('event_teams.fields.state') }}</label><select id="s_{{ $id }}" name="state" class="input">@foreach (__('event_teams.states') as $k => $word)<option value="{{ $k }}" @selected($job->state === $k)>{{ $word }}</option>@endforeach</select></div>
            <div class="col-span-2 sm:col-span-4"><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></div></form></details>
@endif
