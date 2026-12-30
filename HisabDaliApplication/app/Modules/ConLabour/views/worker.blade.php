{{-- M45.03 One worker or gang leader: owed, work, jobs, payments, rates. Needs what LabourWorkerController::show gives. Added by hand (batch 28). --}}
@php
    use App\Modules\ConLabour\Support\ConLabourSettings; use App\Modules\ConLabour\Support\Rates; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('service.contractor.labour.manage'); $gang = $worker->skill === 'sardar' || $jobs->isNotEmpty() || array_diff_key($rates, [Rates::OVERTIME => 1]) !== [];
@endphp
<x-layouts.panel :title="$worker->name()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_labour.workers') }}" class="btn-link !px-0">← {{ __('con_labour.workers.title') }}</a></p>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $worker->name() }}</h1>
            <p class="text-gray-700">{{ ConLabourSettings::tradeLabel($worker->skill) }} · {{ $worker->daily_rate_paisa ? __('con_labour.per_day', ['sum' => Money::show((int) $worker->daily_rate_paisa)]) : __('con_labour.no_rate') }}@if ($worker->isArchived()) · {{ __('con_labour.workers.left') }}@endif</p>
            @if ($mobile && $worker->party?->mobile)<p class="text-sm"><a href="tel:{{ $worker->party->mobile }}" class="btn-link !px-0">{{ Display::digits($worker->party->mobile) }}</a></p>@endif
            @if ($worker->note)<p class="text-sm text-gray-600">{{ $worker->note }}</p>@endif</div>
        <div class="flex flex-wrap gap-2">
            @if ($owed > 0)@allowed('service.contractor.labour.pay')<a href="{{ route('panel.con_labour.pay', ['worker' => $worker->party_id]) }}" class="btn-primary">{{ __('con_labour.buttons.pay') }}</a>@endallowed @endif
            @if ($manage && $gang && ! $worker->isArchived())<a href="{{ route('panel.con_labour.job.create', ['leader' => $worker->party_id]) }}" class="btn-secondary">{{ __('con_labour.buttons.job') }}</a>@endif
        </div>
    </div>
    @error('labour')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    <dl class="mb-4 grid max-w-3xl grid-cols-2 gap-2 text-sm">
        <div class="card !p-3"><dt class="text-gray-600">{{ __($owed < 0 ? 'con_labour.over_paid' : 'con_labour.owed') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show(abs($owed)) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('con_labour.workers.month') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($month['wage']) }}</dd><dd class="text-gray-600">{{ __('con_labour.days_n', ['n' => Display::quantity($month['days'])]) }}</dd></div>
        @if (! $employee && ($advance > 0 || $advances->isNotEmpty()))<div class="card !p-3"><dt class="text-gray-600">{{ __('con_labour.advance.left') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($advance) }}</dd></div>@endif
    </dl>

    @if ($jobs->isNotEmpty())
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('con_labour.workers.jobs') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($jobs as $job)@include('con_labour::partials.job_item', ['job' => $job, 'f' => $figures[(string) $job->getKey()], 'who' => false])@endforeach</ul></section>
    @endif

    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('con_labour.workers.last') }}</h2>
        @if ($rows->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('con_labour.none') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($rows as $row) @php $d = $details[(string) $row->getKey()] ?? null; $site = $sites[(string) $row->operation_id]; @endphp
            <li @class(['flex justify-between gap-3 py-2', 'text-gray-400 line-through' => $row->isCancelled()])><span class="min-w-0"><a href="{{ route('panel.con_labour.day', [$site->getKey(), $row->worked_on->toDateString()]) }}" class="font-medium hover:underline">{{ Display::date($row->worked_on) }}</a> · {{ $site->name }}<span class="block text-gray-600">@if ($row->pay_basis === 'contract'){{ $row->work }}@else @if ($d?->is_gang){{ ConLabourSettings::tradeLabel($d->trade) }} {{ __('con_labour.people_n', ['n' => Display::number($row->headcount)]) }} · @endif{{ __('con_labour.marks.'.($row->day_portion ?: 'full')) }}@if ($d?->overtime_hours) + {{ __('con_labour.hours_n', ['n' => Display::quantity($d->overtime_hours)]) }}@endif @endif</span></span><span class="shrink-0 tabular-nums">{{ Money::show((int) $row->amount_paisa) }}</span></li>
        @endforeach</ul>@endif
    </section>

    <section id="payments" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('con_labour.workers.payments') }}</h2>
        @if ($payments->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('con_labour.payments.none') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($payments as $p)
            <li class="py-2"><div class="flex justify-between gap-3"><span>{{ Display::date($p->paid_on) }}@if ($p->account) · {{ $p->account->label() }}@endif @if ($p->notes)<span class="block text-gray-600">{{ $p->notes }}</span>@endif @if ($p->isReversed())<span class="block text-red-700">{{ __('con_labour.workers.undone') }}: {{ $p->reverse_reason }}</span>@endif</span><span @class(['shrink-0 tabular-nums', 'line-through text-gray-400' => $p->isReversed()])>{{ Money::show($p->settledPaisa()) }}@if ($p->deduct_paisa > 0)<span class="block text-xs text-gray-500">{{ __('wage_payments.off_line', ['amount' => Money::show($p->deduct_paisa)]) }}</span>@endif</span></div>
                @if ($mayUndo && ! $p->isReversed() && ! $p->isLinked())<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ __('con_labour.buttons.undo') }}</summary><form method="POST" action="{{ route('panel.con_labour.wage.undo', $p) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><label class="label" for="undo_{{ $p->getKey() }}">{{ __('con_labour.fields.reason') }}</label><input id="undo_{{ $p->getKey() }}" name="reason" class="input" maxlength="250" required></div><button type="submit" class="btn-danger">{{ __('con_labour.buttons.undo') }}</button></form></details>@endif</li>
        @endforeach</ul>@error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
    </section>

    @include('con_labour::partials.advances')

    @if ($manage)
        <details id="rates" class="card mb-4 max-w-3xl" @if ($gang && array_diff_key($rates, [Rates::OVERTIME => 1]) === [] || $errors->has('kind')) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_labour.workers.rates') }}</summary>
            <p class="mt-1 text-sm text-gray-600">{{ __('con_labour.workers.rates_help') }}</p>
            @if ($rates !== [])<ul class="mt-2 text-sm">@foreach ($rates as $kind => $paisa)<li class="flex justify-between gap-3 py-1"><span>{{ Rates::label($kind) }}</span><span class="tabular-nums">{{ Money::show($paisa) }}</span></li>@endforeach</ul>@endif
            <form method="POST" action="{{ route('panel.con_labour.worker.rate', $worker) }}" class="mt-2 grid grid-cols-2 items-end gap-2" novalidate>@csrf
                <x-form.select name="kind" :label="__('con_labour.fields.kind')" :options="[Rates::OVERTIME => __('con_labour.overtime')] + $trades" required /><x-form.number name="rate" id="rate_of_kind" :label="__('con_labour.fields.amount')" />
                <div class="col-span-2"><button type="submit" class="btn-secondary">{{ __('con_labour.buttons.keep') }}</button></div></form>
        </details>
        <details id="change" class="card mb-4 max-w-3xl" @if ($errors->hasAny(['name', 'mobile', 'trade'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_labour.workers.change') }}</summary>
            <form method="POST" action="{{ route('panel.con_labour.worker.update', $worker) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT') @include('con_labour::partials.worker_form', ['w' => $worker])<button type="submit" class="btn-primary">{{ __('con_labour.buttons.keep') }}</button></form></details>
        <form method="POST" action="{{ route('panel.con_labour.worker.away', $worker) }}">@csrf<input type="hidden" name="away" value="{{ $worker->isArchived() ? 0 : 1 }}"><button type="submit" class="btn-link !px-0 text-sm">{{ __('con_labour.buttons.'.($worker->isArchived() ? 'restore' : 'archive')) }}</button></form>
    @endif
</x-layouts.panel>
