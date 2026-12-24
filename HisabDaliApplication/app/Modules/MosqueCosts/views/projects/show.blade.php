{{-- M48.04 One work of building or repair: spent, given, what is left. Needs what MosqueProjectController::show() gives. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\MosqueCosts\Models\MosqueProject; use App\Modules\MosqueCosts\Support\Projects; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mosque_costs.'.$k, $v); $p = $project; $left = $p->budget_paisa === null ? null : $p->budget_paisa - $spent; @endphp
<x-layouts.panel :title="$p->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_costs.projects.index') }}" class="btn-link !px-0">← {{ $w('nav.projects') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $p->name }}</h1><p class="text-sm text-gray-600">{{ $p->stateLabel() }} · {{ Display::digits($p->number()) }} · {{ $w($p->ends_on ? 'projects.days' : 'projects.day', ['from' => Display::date($p->starts_on), 'until' => Display::date($p->ends_on)]) }}</p>
            @if ($p->notes)<p class="mt-1 max-w-2xl whitespace-pre-line text-sm text-gray-700">{{ $p->notes }}</p>@endif</div>
        <div class="flex flex-wrap gap-2">@if ($may && $p->state() !== MosqueProject::CANCELLED)<a href="{{ route('panel.mosque_costs.create', ['kind' => 'building', 'project' => $p->getKey()]) }}" class="btn-primary">+ {{ $w('projects.cost') }}</a>@endif
            @if ($manage && $p->isOpen())<a href="{{ route('panel.mosque_costs.projects.edit', $p) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif<a href="{{ route('panel.mosque_costs.projects.print', $p) }}" class="btn-secondary">{{ $w('projects.print') }}</a></div>
    </div>
    @foreach (['form', 'step', 'on', 'why'] as $box)@error($box)<p class="error mb-3" role="alert">{{ $message }}</p>@enderror @endforeach
    <section class="card mb-4"><dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <div><dt class="text-gray-600">{{ $w('projects.spent') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ Money::signed($spent) }}</dd></div>
        <div><dt class="text-gray-600">{{ $w('projects.given') }}</dt><dd class="text-lg font-semibold tabular-nums text-emerald-800">{{ Money::signed($given) }}</dd></div>
        @if ($left !== null)<div><dt class="text-gray-600">{{ $w($left < 0 ? 'projects.over' : 'projects.left', ['budget' => Money::show($p->budget_paisa)]) }}</dt><dd @class(['text-lg font-semibold tabular-nums', 'text-amber-800' => $left < 0])>{{ Money::show($left) }}</dd></div>@endif
        <div><dt class="text-gray-600">{{ $w('projects.in_fund', ['fund' => $fundName]) }}</dt><dd @class(['text-lg font-semibold tabular-nums', 'text-amber-800' => $fundHas < 0])>{{ Money::signed($fundHas) }}</dd></div>
    </dl>
        @if ($heads !== [])<h2 class="mt-4 font-semibold">{{ $w('by_heads') }}</h2><ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($heads as $h)<li class="flex justify-between gap-3 py-1.5"><span>{{ $h['name'] }}</span><span class="tabular-nums">{{ Money::signed($h['paisa']) }}</span></li>@endforeach</ul>@endif</section>
    <section class="card mb-4 !p-0"><h2 class="px-4 pt-4 font-semibold">{{ $w('list') }}</h2>
        @if ($costs->isEmpty())<p class="px-4 pb-4 pt-1 text-sm text-gray-600">{{ $w('projects.no_costs') }}</p>@else @include('mosque_costs::partials.costs') @endif</section>
    {{ $costs->links() }}
    @if ($manage && $steps !== [])<section class="mt-4 max-w-2xl space-y-3"><h2 class="font-semibold">{{ $w('projects.next') }}</h2>
        @foreach ($steps as $to)
            @php $reason = Projects::needsReason($p->state(), $to); $asks = $to === MosqueProject::CANCELLED && $errors->has('sure'); @endphp
            <details class="card" @if ((old('to') === $to && $errors->any()) || $asks) open @endif><summary class="cursor-pointer font-medium">{{ $w('steps.'.$p->state().'.'.$to) }}</summary>
                <form method="POST" action="{{ route('panel.mosque_costs.projects.move', $p) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="to" value="{{ $to }}">
                    <x-form.date name="on" :id="'on_'.$to" :label="$w('fields.on')" :value="$today" :max="$today" />
                    @if ($reason)<x-form.text name="reason" :id="'reason_'.$to" :label="$w('fields.reason')" maxlength="200" required />@endif
                    @if ($asks)<div class="rounded-lg bg-amber-50 px-3 py-3 text-sm text-amber-900"><p>{{ $errors->first('sure') }}</p><label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="sure" value="1" class="h-5 w-5"> {{ $w('projects.sure') }}</label></div>@endif
                    <button type="submit" class="{{ $to === MosqueProject::CANCELLED ? 'btn-danger' : 'btn-primary' }}">{{ $w('steps.'.$p->state().'.'.$to) }}</button></form></details>
        @endforeach</section>@endif
</x-layouts.panel>
