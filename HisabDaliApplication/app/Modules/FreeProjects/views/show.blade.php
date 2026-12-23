{{-- M47.01 One project: price, invoices, hours, milestones, steps, and the parts of M47 (partials of their modules, each with its permission). Needs what FreeProjectController::show() gives. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProjects\Models\FreeProject; use App\Modules\FreeProjects\Support\Fx; use App\Modules\FreeProjects\Support\Projects; use App\Modules\FreeTime\Support\Minutes; use App\Support\Access\Access; use App\Support\Display;
    $open = $project->isOpen(); $monthly = $project->kind === FreeProject::MONTHLY;
    $onward = ['planned' => 'active', 'active' => 'completed', 'paused' => 'active'][$project->state] ?? null;
    $words = fn (string $to) => match (true) { $to === 'active' && $project->state === 'paused' => 'resume', $to === 'active' && $project->state === 'completed' => 'back_active', $to === 'planned' && $project->state === 'cancelled' => 'back_planned', default => $to };
    $parts = ['free_invoices' => 'service.freelance.invoice.view', 'free_team' => 'service.freelance.team.view', 'free_renewals' => 'service.freelance.renewal.view'];
    $split = (int) $project->milestones->sum('price_minor'); $f = fn (string $k) => __('free_projects.milestones.fields.'.$k);
@endphp
<x-layouts.panel :title="$project->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_projects.index') }}" class="btn-link !px-0">← {{ __('free_projects.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ $project->name }}</h1>
            <p class="text-gray-700"><a href="{{ route('panel.free_clients.show', $project->party_id) }}" class="underline">{{ $project->party->name }}</a></p>
            <p class="mt-1 text-sm text-gray-600">{{ Display::digits($project->number()) }} · @include('free_projects::partials.state') @include('free_projects::partials.days')</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($open)@allowed('service.freelance.time.record')<a href="{{ route('panel.free_time.index', ['project' => $project->getKey()]) }}" class="btn-primary">{{ __('free_projects.show.write_time') }}</a>@endallowed
                @allowed('service.freelance.invoice.create')<a href="{{ route('panel.free_projects.bill', $project) }}" class="btn-secondary">{{ __('free_projects.show.invoice') }}</a>@endallowed @endif
            @allowed('service.freelance.profit.view')<a href="{{ route('panel.free_profit.show', $project) }}" class="btn-secondary">{{ __('free_projects.show.profit') }}</a>@endallowed
            @if ($manage && $open)<a href="{{ route('panel.free_projects.edit', $project) }}" class="btn-secondary">{{ __('free_projects.edit') }}</a>@endif
        </div>
    </div>

    <section class="card mb-4"><dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        @if ($seesPrice)<div><dt class="text-gray-600">{{ __('free_projects.show.agreed') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ $project->priceText() ?: __('free_projects.price_open') }}</dd></div>@endif
        @if ($toBill && ($toBill['minor'] > 0 || $toBill['minutes'] > 0))<div><dt class="text-gray-600">{{ __('free_projects.show.to_bill') }}</dt><dd class="text-lg font-semibold tabular-nums text-amber-800">{{ Fx::show($toBill['minor'], $project->currency) }}</dd></div>@endif
        @if ($minutes > 0 || $project->cap_minutes)<div><dt class="text-gray-600">{{ __('free_projects.show.hours') }}@if ($monthly) ({{ __('free_projects.months.'.(int) substr($today, 5, 2)) }})@endif</dt><dd class="text-lg font-semibold tabular-nums">{{ Minutes::show($minutes) }}</dd>
            @if ($project->cap_minutes)<dd @class(['text-xs', 'text-gray-600' => $minutes <= $project->cap_minutes, 'text-red-700' => $minutes > $project->cap_minutes])>{{ $minutes > $project->cap_minutes ? __('free_projects.show.cap_over') : '' }} {{ __('free_projects.show.hours_cap', ['cap' => Display::number(intdiv($project->cap_minutes, 60))]) }}</dd>@endif</div>@endif
    </dl></section>

    <section class="card mb-4" id="milestones"><h2 class="font-semibold">{{ __('free_projects.milestones.'.($monthly ? 'title_month' : 'title')) }}</h2>
        @if (old('_method') === 'PUT')@foreach (['ms_name', 'ms_due', 'ms_price'] as $box)@error($box)<p class="error">{{ $message }}</p>@enderror @endforeach @endif
        @if ($project->milestones->isEmpty())<p class="help">{{ __('free_projects.milestones.help') }}</p>
        @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($project->milestones as $m)
            <li class="py-2 text-sm"><div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                <span class="min-w-0 flex-1"><span class="font-medium">{{ $m->name }}</span><span class="block text-xs text-gray-600">@if ($m->isBilled()){{ __('free_projects.milestones.billed') }}@elseif ($m->done_on){{ __('free_projects.milestones.done_on', ['date' => Display::date($m->done_on)]) }}@elseif ($m->due_on)<span @class(['text-red-700' => $m->isLate($today)])>{{ __('free_projects.milestones.due', ['date' => Display::date($m->due_on)]) }}@if ($m->isLate($today)) · {{ __('free_projects.milestones.late') }}@endif</span>@endif</span></span>
                @if ($seesPrice)<span class="shrink-0 font-semibold tabular-nums">{{ Fx::show($m->price_minor, $project->currency) }}</span>@endif
                @if ($manage && $open && ! $m->isBilled())<form method="POST" action="{{ route('panel.free_projects.milestones.done', [$project, $m]) }}">@csrf<input type="hidden" name="done" value="{{ $m->done_on ? 0 : 1 }}"><button type="submit" class="{{ $m->done_on ? 'btn-link' : 'btn-secondary' }}">{{ __('free_projects.milestones.'.($m->done_on ? 'undo' : 'done')) }}</button></form>@endif
            </div>
                @if ($manage && $open && ! $m->isBilled())<details class="mt-1"><summary class="cursor-pointer text-xs text-gray-600">{{ __('free_projects.milestones.change') }}</summary>
                    <form method="POST" action="{{ route('panel.free_projects.milestones.update', [$project, $m]) }}" class="mt-2 grid gap-2 sm:grid-cols-4" novalidate>@csrf @method('PUT')
                        <div class="sm:col-span-2"><label class="label" for="mn_{{ $loop->index }}">{{ $f('ms_name') }}</label><input id="mn_{{ $loop->index }}" name="ms_name" value="{{ $m->name }}" maxlength="150" class="input"></div>
                        <div><label class="label" for="md_{{ $loop->index }}">{{ $f('ms_due') }}</label><input id="md_{{ $loop->index }}" type="date" name="ms_due" value="{{ $m->due_on?->toDateString() }}" class="input"></div>
                        <div><label class="label" for="mp_{{ $loop->index }}">{{ $f('ms_price') }}</label><input id="mp_{{ $loop->index }}" name="ms_price" inputmode="decimal" value="{{ Display::digits(Fx::plain($m->price_minor)) }}" class="input"></div>
                        <div class="sm:col-span-4"><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></div></form>
                    <form method="POST" action="{{ route('panel.free_projects.milestones.destroy', [$project, $m]) }}" class="mt-2" onsubmit="return confirm(@js(__('free_projects.milestones.remove_sure')))">@csrf @method('DELETE')<button type="submit" class="btn-link text-red-700">{{ __('free_projects.milestones.remove') }}</button></form></details>@endif
            </li>@endforeach</ul>
            @if ($seesPrice && $project->kind === 'fixed')<p class="mt-2 text-sm text-gray-700">{{ $project->price_minor !== null && $split !== $project->price_minor ? __('free_projects.milestones.differs', ['sum' => Fx::show($split, $project->currency), 'price' => $project->priceText()]) : __('free_projects.milestones.sum', ['sum' => Fx::show($split, $project->currency)]) }}</p>@endif
        @endif
        @if ($manage && $open)<details class="mt-3" @if (old('ms_name') !== null && old('_method') === null) open @endif><summary class="cursor-pointer py-1 text-sm font-medium text-emerald-800">+ {{ __('free_projects.milestones.add') }}</summary>
            <form method="POST" action="{{ route('panel.free_projects.milestones.store', $project) }}" class="mt-2 grid gap-3 sm:grid-cols-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $milestoneKey }}">
                <div class="sm:col-span-2"><x-form.text name="ms_name" :label="$f('ms_name')" maxlength="150" required /></div><x-form.date name="ms_due" :label="$f('ms_due')" /><x-form.number name="ms_price" :label="$f('ms_price').' ('.$project->currency.')'" required />
                <div class="sm:col-span-4"><button type="submit" class="btn-primary">{{ __('free_projects.milestones.add') }}</button></div></form></details>@endif
    </section>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($parts as $part => $key)@if (Access::allows($key))@includeIf($part.'::partials.project', ['project' => $project])@endif @endforeach

        <section class="card" aria-labelledby="details-title"><h2 id="details-title" class="mb-2 font-semibold">{{ __('free_projects.show.details') }}</h2>
            <dl class="space-y-2 text-sm">
                <div><dd>{{ $project->ends_on ? __('free_projects.show.from_to', ['from' => Display::date($project->starts_on), 'to' => Display::date($project->ends_on)]) : __('free_projects.show.from', ['from' => Display::date($project->starts_on)]) }}</dd></div>
                @if ($project->completed_on)<div><dd>{{ __('free_projects.show.handed', ['date' => Display::date($project->completed_on)]) }}</dd></div>@endif
                @if ($project->cancelled_on)<div><dd>{{ __('free_projects.show.cancelled', ['date' => Display::date($project->cancelled_on)]) }}</dd></div>@endif
                <div class="flex gap-2"><dt class="text-gray-600">{{ __('free_projects.show.source') }}:</dt><dd>{{ $project->sourceLabel() }}</dd></div>
                <div class="flex gap-2"><dt class="text-gray-600">{{ __('free_projects.fields.kind') }}:</dt><dd>{{ __('free_projects.kinds.'.$project->kind) }}</dd></div>
                <div class="flex gap-2"><dt class="text-gray-600">{{ __('free_projects.show.team') }}:</dt><dd>{{ $project->people->map(fn ($p) => $p->name())->implode(', ') ?: __('free_projects.show.no_team') }}</dd></div>
                @if ($byPerson && $byPerson->isNotEmpty())<div><dt class="text-gray-600">{{ __('free_projects.show.hours') }}:</dt><dd><ul>@foreach ($byPerson as $name => $m)<li class="flex justify-between gap-3"><span>{{ $name }}</span><span class="tabular-nums">{{ Minutes::short((int) $m) }}</span></li>@endforeach</ul></dd></div>@endif
                @if ($project->notes)<div><dd class="whitespace-pre-line text-gray-700">{{ $project->notes }}</dd></div>@endif
            </dl>
        </section>

        @if ($seesPrice && ($changes->isNotEmpty() || ($manage && $open)))<section class="card"><h2 class="font-semibold">{{ __('free_projects.price.'.($manage && $open ? 'title' : 'history')) }}</h2>
            @if ($changes->isNotEmpty())<ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($changes as $c)<li class="py-1.5"><span class="tabular-nums">{{ $c->old_minor === null ? __('free_projects.price.line_first', ['new' => Fx::show($c->new_minor, $project->currency)]) : __('free_projects.price.line', ['old' => Fx::show($c->old_minor, $project->currency), 'new' => Fx::show($c->new_minor, $project->currency)]) }}</span><span class="block text-xs text-gray-600">{{ Display::date($c->on_day) }} · {{ $c->reason }}</span></li>@endforeach</ul>@endif
            @if ($manage && $open)<details class="mt-2" @if ($errors->hasAny(['new_price', 'price_reason', 'price', 'reason']) && old('new_price') !== null) open @endif><summary class="cursor-pointer py-1 text-sm font-medium text-emerald-800">{{ __('free_projects.price.title') }}</summary>
                <form method="POST" action="{{ route('panel.free_projects.price', $project) }}" class="mt-2 space-y-3" novalidate>@csrf<p class="help">{{ __('free_projects.price.help') }}</p>
                    <x-form.number name="new_price" :label="__('free_projects.price.new', ['currency' => $project->currency])" required /><x-form.text name="price_reason" :label="__('free_projects.price.reason')" maxlength="250" />@if (old('new_price') !== null)@error('reason')<p class="error">{{ $message }}</p>@enderror @endif
                    <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>@endif
        </section>@endif
    </div>

    @if ($manage)
        <section class="card mt-4" id="state"><h2 class="font-semibold">{{ __('free_projects.move.title') }}: {{ $project->stateLabel() }}</h2>
            @foreach ($steps as $to)
                @php $asks = $to === FreeProject::CANCELLED && $booked; @endphp
                <details class="mt-3 rounded-lg border border-gray-200 px-3 py-2" @if (old('to') === $to) open @endif><summary @class(['cursor-pointer py-1 font-medium', 'text-emerald-800' => $to === $onward, 'text-red-700' => $to === 'cancelled', 'text-gray-700' => $to !== $onward && $to !== 'cancelled'])>{{ __('free_projects.move.'.$words($to)) }}</summary>
                    <form method="POST" action="{{ route('panel.free_projects.move', $project) }}" class="mt-2 max-w-md space-y-3" novalidate>@csrf<input type="hidden" name="to" value="{{ $to }}">
                        @if (Lang::has('free_projects.move.help.'.$to))<p class="help">{{ __('free_projects.move.help.'.$to) }}</p>@endif
                        @if ($asks)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('free_projects.move.booked') }}</p>@endif
                        @if ($to !== 'planned')<x-form.date name="on" :id="'on_'.$to" :label="__('free_projects.move.fields.on')" :value="$to === 'active' && $project->state === 'planned' ? min($project->starts_on->toDateString(), $today) : $today" :max="$today" />@endif
                        @if (Projects::needsReason($project->state, $to))<x-form.text name="reason" :id="'reason_'.$to" :label="__('free_projects.move.fields.reason')" maxlength="250" required />@endif
                        @if ($asks)<x-form.checkbox name="sure" :id="'sure_'.$to" :label="__('free_projects.move.sure')" />@endif
                        <button type="submit" class="{{ $to === 'cancelled' ? 'btn-danger' : ($to === $onward ? 'btn-primary' : 'btn-secondary') }}">{{ __('free_projects.move.'.$words($to)) }}</button>
                    </form></details>
            @endforeach
        </section>
    @endif
</x-layouts.panel>
