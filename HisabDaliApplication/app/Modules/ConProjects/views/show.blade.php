{{-- M45.01 One project: its sums, how far it is, the parts of M45 (partials of their modules), extra work, steps, papers. Needs what ConProjectController::show() gives. Added by hand (batch 28). --}}
@php
    use App\Modules\ConProjects\Models\ConProject; use App\Modules\ConProjects\Support\Projects; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('service.contractor.project.manage'); $extra = $project->contract_paisa === null ? 0 : $project->contract_paisa - $project->base_paisa; $budget = $project->budget();
    $onward = ['planned' => 'active', 'active' => 'completed', 'paused' => 'active', 'completed' => 'closed'][$project->state] ?? null;
    $words = fn (string $to) => match (true) { $to === 'active' && $project->state === 'paused' => 'resume', $to === 'active' && $project->state === 'completed' => 'back_active', $to === 'completed' && $project->state === 'closed' => 'back_completed', $to === 'planned' && $project->state === 'cancelled' => 'back_planned', default => $to };
    $parts = ['con_costs' => 'service.contractor.cost.view', 'con_materials' => 'service.contractor.material.view', 'con_labour' => 'service.contractor.labour.view', 'con_bills' => 'service.contractor.bill.view'];
@endphp
<x-layouts.panel :title="$project->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_projects.index') }}" class="btn-link !px-0">← {{ __('con_projects.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ $project->name }}</h1>
            <p class="text-gray-700">{{ $project->party->name }}@if ($project->party->mobile)@allowed('core.party.party.view') · <a href="tel:{{ $project->party->mobile }}" class="underline">{{ __('con_projects.show.call') }}</a>@endallowed @endif</p>
            <p class="mt-1 text-sm text-gray-600">{{ Display::digits($project->number()) }} · @include('con_projects::partials.state') @include('con_projects::partials.days')</p></div>
        <div class="flex flex-wrap gap-2">
            @if (Route::has('panel.con_profit.show'))@allowed('service.contractor.profit.view')<a href="{{ route('panel.con_profit.show', $project) }}" class="btn-secondary">{{ __('con_projects.show.profit') }}</a>@endallowed @endif
            @if ($manage && $project->isOpen())<a href="{{ route('panel.con_projects.edit', $project) }}" class="btn-secondary">{{ __('con_projects.edit') }}</a>@endif
        </div>
    </div>

    @if ($seesContract || $seesCost)
        <section class="card mb-4"><dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            @if ($seesContract)
                <div><dt class="text-gray-600">{{ __('con_projects.show.contract') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ $project->hasContract() ? Money::show($project->contract_paisa) : __('con_projects.contract_open') }}</dd>@if ($extra !== 0)<dd class="text-xs text-gray-600">{{ __('con_projects.show.first') }}: {{ Money::show($project->base_paisa) }}; {{ __('con_projects.show.extra') }}: {{ Money::signed($extra) }}</dd>@endif</div>
                <div><dt class="text-gray-600">{{ __('con_projects.show.billed') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($sums['billed']) }}</dd></div>
                @if ($sums['left_to_bill'] !== null)<div><dt class="text-gray-600">{{ __('con_projects.show.'.($sums['left_to_bill'] < 0 ? 'over_billed' : 'left_to_bill')) }}</dt><dd @class(['text-lg font-semibold tabular-nums', 'text-amber-800' => $sums['left_to_bill'] < 0])>{{ Money::show($sums['left_to_bill']) }}</dd></div>@endif
            @endif
            @if ($seesCost)<div><dt class="text-gray-600">{{ __('con_projects.show.cost') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($sums['cost']) }}</dd>@if ($budget !== null && $seesContract)<dd class="text-xs text-gray-600">{{ __('con_projects.show.budget') }}: {{ Money::show($budget) }}</dd>@endif</div>@endif
        </dl></section>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card" aria-labelledby="progress-title"><div class="mb-3 flex items-center justify-between gap-3"><h2 id="progress-title" class="font-semibold">{{ __('con_projects.progress.title') }}</h2><a href="{{ route('panel.con_progress.show', $project) }}" class="btn-link !px-0 text-sm">{{ __('con_projects.progress.'.($mayWrite && $project->isOpen() ? 'write' : 'entries')) }}</a></div>
            @include('con_projects::partials.bars')
        </section>
        @foreach ($parts as $part => $key)@if (Access::allows($key))@includeIf($part.'::partials.project', ['project' => $project])@endif @endforeach

        <section class="card" aria-labelledby="details-title"><h2 id="details-title" class="mb-2 font-semibold">{{ __('con_projects.show.details') }}</h2>
            <dl class="space-y-2 text-sm">
                <div><dt class="sr-only">{{ __('con_projects.fields.starts_on') }}</dt><dd>{{ $project->ends_on ? __('con_projects.show.from_to', ['from' => Display::date($project->starts_on), 'to' => Display::date($project->ends_on)]) : __('con_projects.show.from', ['from' => Display::date($project->starts_on)]) }}</dd></div>
                @if ($project->handed_over_on)<div><dd>{{ __('con_projects.show.handed', ['date' => Display::date($project->handed_over_on)]) }}</dd></div>@endif
                @if ($project->defects_until)<div><dd>{{ __('con_projects.show.defects', ['date' => Display::date($project->defects_until)]) }}</dd></div>@endif
                @if ($project->closed_on)<div><dd>{{ __('con_projects.show.closed', ['date' => Display::date($project->closed_on)]) }}</dd></div>@endif
                <div><dd>{{ __('con_projects.'.($project->is_government ? 'government' : 'private')) }}@if ($project->tender_no) · {{ __('con_projects.fields.tender_no') }}: {{ $project->tender_no }}@endif @if ($project->work_order_no) · {{ __('con_projects.fields.work_order_no') }}: {{ $project->work_order_no }}@endif</dd></div>
                @if ($seesContract && $project->retention_bp !== null)<div><dd>{{ __('con_projects.show.retention', ['percent' => $project->retentionText()]) }}</dd></div>@endif
                @if ($project->placeText() !== '')<div class="flex gap-2"><dt class="text-gray-600">{{ __('con_projects.show.place') }}:</dt><dd>{{ $project->placeText() }}</dd></div>@endif
                @if ($project->manager)<div class="flex gap-2"><dt class="text-gray-600">{{ __('con_projects.show.manager') }}:</dt><dd>{{ $project->manager->name }}</dd></div>@endif
                @if ($project->notes)<div><dd class="whitespace-pre-line text-gray-700">{{ $project->notes }}</dd></div>@endif
            </dl>
            @allowed('core.party.party.view')<p class="mt-3 text-sm"><a href="{{ route('panel.parties.show', $project->party) }}" class="underline">{{ __('con_projects.show.client_page') }}</a></p>@endallowed
        </section>
    </div>

    @if ($seesContract && ($project->extras->isNotEmpty() || ($manage && $project->isOpen() && $project->hasContract())))
        <section class="card mt-4" id="extra"><h2 class="font-semibold">{{ __('con_projects.extra.title') }}</h2><p class="help">{{ __('con_projects.extra.help') }}</p>
            @if ($project->extras->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('con_projects.extra.none') }}</p>
            @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($project->extras as $change)
                <li class="py-2 text-sm"><div class="flex items-start justify-between gap-3"><span @class(['min-w-0', 'line-through text-gray-500' => $change->cancelled_at])>{{ $change->what }}<span class="block text-xs text-gray-600">{{ Display::date($change->on_day) }}@if ($change->paper_no) · {{ $change->paper_no }}@endif</span></span><span @class(['shrink-0 font-semibold tabular-nums', 'line-through text-gray-500' => $change->cancelled_at])>{{ Money::signed($change->amount_paisa) }}</span></div>
                    @if ($change->cancelled_at)<p class="text-xs text-gray-600">{{ __('con_projects.extra.taken_back', ['reason' => $change->cancel_reason]) }}</p>
                    @elseif ($manage && $project->isOpen())<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ __('con_projects.extra.take_back') }}</summary><form method="POST" action="{{ route('panel.con_projects.changes.cancel', [$project, $change]) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf<div><label class="label" for="er_{{ $loop->index }}">{{ __('con_projects.move.fields.reason') }}</label><input id="er_{{ $loop->index }}" name="extra_reason" maxlength="250" required class="input"></div><button type="submit" class="btn-danger">{{ __('con_projects.extra.take_back') }}</button></form></details>@endif
                </li>@endforeach</ul>@endif
            @error('extra_reason')<p class="error">{{ $message }}</p>@enderror
            @if ($manage && $project->isOpen() && $project->hasContract())
                <details class="mt-3" @if ($errors->hasAny(['extra_way', 'extra_day', 'extra_what', 'extra_amount', 'extra_paper', 'contract'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-800">+ {{ __('con_projects.extra.add') }}</summary>
                    <form method="POST" action="{{ route('panel.con_projects.changes.store', $project) }}" class="mt-3 grid max-w-2xl gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $extraKey }}">
                        @error('contract')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
                        <x-form.select name="extra_way" :label="__('con_projects.extra.fields.extra_way')" :options="['more' => __('con_projects.extra.more'), 'less' => __('con_projects.extra.less')]" value="more" />
                        <x-form.number name="extra_amount" :label="__('con_projects.extra.fields.extra_amount')" required />
                        <div class="sm:col-span-2"><x-form.text name="extra_what" :label="__('con_projects.extra.fields.extra_what')" maxlength="250" required /></div>
                        <x-form.date name="extra_day" :label="__('con_projects.extra.fields.extra_day')" :value="$today" required /><x-form.text name="extra_paper" :label="__('con_projects.extra.fields.extra_paper')" maxlength="80" />
                        <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('con_projects.extra.add') }}</button></div>
                    </form>
                </details>
            @endif
        </section>
    @endif

    @if ($manage)
        <section class="card mt-4" id="state"><h2 class="font-semibold">{{ __('con_projects.move.title') }}: {{ $project->stateLabel() }}</h2>
            @foreach ($steps as $to)
                @php $reason = Projects::needsReason($project->state, $to); $ends = in_array($to, [ConProject::CLOSED, ConProject::CANCELLED], true); $asks = $ends && $still !== []; $hands = $to === ConProject::COMPLETED && $project->state !== ConProject::CLOSED; @endphp
                <details class="mt-3 rounded-lg border border-gray-200 px-3 py-2" @if (old('to') === $to) open @endif><summary @class(['cursor-pointer py-1 font-medium', 'text-emerald-800' => $to === $onward, 'text-red-700' => $to === 'cancelled', 'text-gray-700' => $to !== $onward && $to !== 'cancelled'])>{{ __('con_projects.move.'.$words($to)) }}</summary>
                    <form method="POST" action="{{ route('panel.con_projects.move', $project) }}" class="mt-2 max-w-md space-y-3" novalidate>@csrf<input type="hidden" name="to" value="{{ $to }}">
                        @if (Lang::has('con_projects.move.help.'.$to) && ! ($to === 'completed' && ! $hands))<p class="help">{{ __('con_projects.move.help.'.$to) }}</p>@endif
                        @if ($asks)<div class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><p class="font-medium">{{ __('con_projects.move.still') }}</p><ul class="list-disc pl-5">@foreach ($still as $line)<li>{{ $line }}</li>@endforeach</ul></div>@endif
                        @if ($to !== 'planned')<x-form.date name="on" :id="'on_'.$to" :label="__('con_projects.move.fields.on')" :value="$to === 'active' && $project->state === 'planned' ? min($project->starts_on->toDateString(), $today) : $today" :max="$today" />@endif
                        @if ($hands)<x-form.date name="defects_until" id="defects_until" :label="__('con_projects.move.fields.defects_until')" :help="__('con_projects.move.help.defects_until')" />@endif
                        @if ($reason)<x-form.text name="reason" :id="'reason_'.$to" :label="__('con_projects.move.fields.reason')" maxlength="250" required />@endif
                        @if ($asks)<x-form.checkbox name="sure" :id="'sure_'.$to" :label="__('con_projects.move.sure')" />@endif
                        <button type="submit" class="{{ $to === 'cancelled' ? 'btn-danger' : ($to === $onward ? 'btn-primary' : 'btn-secondary') }}">{{ __('con_projects.move.'.$words($to)) }}</button>
                    </form>
                </details>
            @endforeach
        </section>
    @endif

    @if ($papers)@allowed('core.document.document.view')<div class="mt-4"><h2 class="mb-2 font-semibold">{{ __('con_projects.show.papers') }}</h2>@include('documents::partials.attached', ['owner' => $project->operation, 'only' => 'papers'])</div>@endallowed @endif
</x-layouts.panel>
