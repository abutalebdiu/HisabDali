{{-- M45.03 One piece of fixed price work. Needs $job, $figures, $works, $today, $formKey, $worker, $mayUndo. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $f = $figures; $unit = $job->unit ? ' '.$job->unit : '';
    $open = $job->isOpen() && $job->project->isOpen();
@endphp
<x-layouts.panel :title="$job->what">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_labour.jobs') }}" class="btn-link !px-0">← {{ __('con_labour.jobs.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $job->what }}</h1>
    <p class="mb-3 text-gray-700">@if ($worker)<a href="{{ route('panel.con_labour.worker', $worker) }}" class="btn-link !px-0">{{ $job->party?->name }}</a>@else{{ $job->party?->name }}@endif · {{ $job->project->name }} · {{ Display::date($job->agreed_on) }} · {{ __('con_labour.job_states.'.$job->state) }}</p>
    @error('labour')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    <dl class="mb-1 grid max-w-3xl grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('con_labour.jobs.agreed') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($job->total_paisa) }}</dd>@if ($job->quantity !== null)<dd class="text-xs text-gray-600">{{ Display::quantity($job->quantity).$unit }}@if ($job->rate_paisa) × {{ Money::show($job->rate_paisa) }}@endif</dd>@endif</div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('con_labour.jobs.done') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($f['paisa']) }}</dd>@if ($f['quantity'] > 0)<dd class="text-xs text-gray-600">{{ Display::quantity($f['quantity']).$unit }}</dd>@endif</div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('con_labour.jobs.paid') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($f['paid']) }}</dd>@if ($f['owed'] > 0)<dd class="text-xs text-rose-700">{{ __('con_labour.jobs.owed') }} {{ Money::show($f['owed']) }}</dd>@endif</div>
        <div class="card !p-3">@if ($f['over'] > 0)<dt class="text-amber-800">{{ __('con_labour.jobs.over') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($f['over']) }}</dd>@else<dt class="text-gray-600">{{ __('con_labour.jobs.left') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($f['left']) }}</dd>@endif</div>
    </dl>
    <p class="mb-4 text-xs text-gray-600">{{ __('con_labour.jobs.order') }}</p>
    @if ($job->note)<p class="card mb-4 max-w-3xl text-sm">{{ $job->note }}</p>@endif
    @if ($f['owed'] > 0)@allowed('service.contractor.labour.pay')<p class="mb-4"><a href="{{ route('panel.con_labour.pay', ['worker' => $job->party_id]) }}" class="btn-secondary">{{ __('con_labour.buttons.pay') }}</a></p>@endallowed @endif

    @if ($open)@allowed('service.contractor.labour.record')
        <form id="work" method="POST" action="{{ route('panel.con_labour.job.work', $job) }}" class="card mb-4 max-w-3xl space-y-3" novalidate>
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            <h2 class="font-semibold">{{ __('con_labour.buttons.work') }}</h2>
            @if ($job->rate_paisa)<p class="text-sm text-gray-600">{{ __('con_labour.jobs.by_rate', ['sum' => Money::show($job->rate_paisa)]) }}</p>@endif
            <div class="grid grid-cols-2 gap-3">
                <x-form.number name="quantity" :label="__('con_labour.fields.quantity').($job->unit ? ' ('.$job->unit.')' : '')" />
                @unless ($job->rate_paisa)<x-form.number name="amount" :label="__('con_labour.fields.amount')" required />@endunless
                <x-form.date name="day" :label="__('con_labour.fields.day')" :value="$today" required />
            </div>
            @if (session('labour_refused') === 'over_agreed')<label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="yes" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600">{{ __('con_labour.jobs.over_yes') }}</label><x-form.text name="over" :label="__('con_labour.fields.over')" maxlength="250" />
            @else @error('over')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
            <button type="submit" class="btn-primary">{{ __('con_labour.buttons.work') }}</button>
        </form>
    @endallowed @endif

    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('con_labour.jobs.works') }}</h2>
        @if ($works->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('con_labour.jobs.no_works') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($works as $work) @php $row = $work->attendance; @endphp
            <li class="py-2"><div @class(['flex justify-between gap-3', 'text-gray-400 line-through' => $row->isCancelled()])><span>{{ Display::date($row->worked_on) }}@if ($work->quantity !== null) · {{ Display::quantity($work->quantity).$unit }}@endif</span><span class="tabular-nums">{{ Money::show((int) $row->amount_paisa) }}</span></div>
                @if ($work->over_reason)<p class="text-amber-800">{{ __('con_labour.jobs.over') }}: {{ $work->over_reason }}</p>@endif
                @if ($row->isCancelled())<p class="text-red-700">{{ __('con_labour.row.cancelled') }}: {{ $row->cancel_reason }}</p>
                @elseif ($mayUndo)<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ __('con_labour.buttons.undo') }}</summary><form method="POST" action="{{ route('panel.con_labour.row.cancel', $row) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><label class="label" for="undo_{{ $row->getKey() }}">{{ __('con_labour.fields.reason') }}</label><input id="undo_{{ $row->getKey() }}" name="reason" class="input" maxlength="250" required></div><button type="submit" class="btn-danger">{{ __('con_labour.buttons.undo') }}</button></form></details>@endif</li>
        @endforeach</ul>@error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
    </section>

    @allowed('service.contractor.labour.manage')
        <div class="flex flex-wrap items-center gap-2">
            @if ($job->isOpen() && $f['paisa'] > 0)<form method="POST" action="{{ route('panel.con_labour.job.state', $job) }}">@csrf<input type="hidden" name="to" value="done"><button type="submit" class="btn-secondary">{{ __('con_labour.buttons.job_done') }}</button></form>
            @elseif ($job->isOpen())<form method="POST" action="{{ route('panel.con_labour.job.state', $job) }}">@csrf<input type="hidden" name="to" value="cancelled"><button type="submit" class="btn-danger">{{ __('con_labour.buttons.job_cancel') }}</button></form><span class="text-xs text-gray-600">{{ __('con_labour.jobs.cancel_help') }}</span>
            @elseif ($job->state === 'done')<form method="POST" action="{{ route('panel.con_labour.job.state', $job) }}">@csrf<input type="hidden" name="to" value="open"><button type="submit" class="btn-secondary">{{ __('con_labour.buttons.job_open') }}</button></form>@endif
        </div>
    @endallowed
</x-layouts.panel>
