{{-- M45.02 All costs of one project (/panel/con_costs?project=&by=). Needs $project, $by, $filter, $sums, $parties, $lines, $rows, $machines, $own, $manages, $formats. Added by hand (batch 28). --}}
@php
    use App\Modules\ConProfit\Support\Profit; use App\Modules\Ledger\Support\Money; use App\Support\Display; $id = (string) $project->getKey();
    $now = array_filter(['project' => $id] + $filter); $here = fn (array $more) => route('panel.con_costs.index', array_filter($more + $now + ['by' => $by]));
@endphp
<x-layouts.panel :title="$project->name.' · '.__('con_costs.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_costs.index') }}" class="btn-link !px-0">← {{ __('con_costs.title') }}</a></p>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $project->name }}</h1><p class="text-sm text-gray-600">{{ $project->party?->name }} · {{ $project->stateLabel() }}</p></div>
        @if ($project->isOpen())@allowed('service.contractor.cost.create')<a href="{{ route('panel.con_costs.create', ['project' => $id]) }}" class="btn-primary">+ {{ __('con_costs.new') }}</a>@endallowed @endif
    </div>
    @if ($project->isOver())<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('con_costs.over_note', ['state' => $project->stateLabel()]) }}</p>@endif

    <dl class="mb-4 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3 lg:grid-cols-5">
        @foreach (Profit::COSTS as $k)@continue($sums[$k] === 0 && in_array($k, ['tax', 'lost'], true))<div class="card !p-3"><dt class="text-gray-600"><a href="{{ $here(['kind' => $k, 'by' => 'lines']) }}" class="hover:underline">{{ __('con_costs.kinds.'.$k) }}</a></dt><dd class="font-semibold tabular-nums">{{ Money::signed($sums[$k]) }}</dd></div>@endforeach
        <div class="card !p-3"><dt class="text-gray-600">{{ __('con_costs.total') }}</dt><dd class="font-semibold tabular-nums">{{ Money::signed($sums['cost']) }}</dd></div>
    </dl>

    <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('con_costs.title') }}">@foreach (\App\Modules\ConCosts\Controllers\SiteCostController::VIEWS as $one)<a href="{{ $here(['by' => $one]) }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-600 text-white' => $by === $one, 'border-gray-300 bg-white text-gray-800' => $by !== $one]) @if ($by === $one) aria-current="page" @endif>{{ __('con_costs.views.'.$one) }}</a>@endforeach</nav>
    <form method="GET" action="{{ route('panel.con_costs.index') }}" class="mb-3 flex flex-wrap items-end gap-2"><input type="hidden" name="project" value="{{ $id }}"><input type="hidden" name="by" value="{{ $by }}">
        @if ($by !== 'machine')
            <select name="kind" class="input max-w-[12rem]" aria-label="{{ __('con_costs.fields.kind') }}"><option value="">{{ __('con_costs.filter.all_kinds') }}</option>@foreach (Profit::COSTS as $k)<option value="{{ $k }}" @selected($filter['kind'] === $k)>{{ __('con_costs.kinds.'.$k) }}</option>@endforeach</select>
            @if ($parties !== [])<select name="party" class="input max-w-[12rem]" aria-label="{{ __('con_costs.fields.party_id') }}"><option value="">{{ __('con_costs.filter.everybody') }}</option>@foreach ($parties as $pid => $name)<option value="{{ $pid }}" @selected($filter['party'] === $pid)>{{ $name }}</option>@endforeach</select>@endif
        @endif
        @include('con_costs::partials.days')<button type="submit" class="btn-secondary">{{ __('con_costs.filter.show') }}</button>
    </form>

    @if ($by === 'lines')
        <section class="card">@if ($lines->isEmpty())<p class="text-sm text-gray-600">{{ __('con_costs.lines_none') }}</p>@else @include('con_costs::partials.lines')<div class="mt-3">{{ $lines->links() }}</div>@endif</section>
    @elseif ($by === 'machine')
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('con_costs.machines.title') }}</h2>
            @if ($machines === [])<p class="mt-1 text-sm text-gray-600">{{ __('con_costs.machines.none') }}</p>
            @else<ul class="divide-y divide-gray-100 text-sm">@foreach ($machines as $m)<li class="flex items-start justify-between gap-3 py-2.5"><div class="min-w-0"><p class="break-words font-medium">{{ $m['machine'] }}@if ($m['own']) <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-normal text-emerald-800">{{ __('con_costs.machines.own') }}</span>@endif</p><p class="text-gray-600">{{ __('con_costs.machines.times', ['n' => Display::number($m['times'])]) }}</p></div><div class="shrink-0 text-right">@if ($m['qty'] > 0)<p class="font-semibold">{{ __('con_costs.per_n.'.($m['per'] ?? 'day'), ['n' => Display::quantity($m['qty'])]) }}</p>@endif @if ($m['paisa'] > 0)<p class="tabular-nums text-gray-700">{{ Money::show($m['paisa']) }}</p>@endif</div></li>@endforeach</ul>@endif
        </section>
        @if ($own !== [] && $own->isNotEmpty())
            <section class="card max-w-2xl"><h2 class="font-semibold">{{ __('con_costs.machines.own_days') }}</h2><p class="text-sm text-gray-600">{{ __('con_costs.machines.own_help') }}</p>
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($own as $row)<li class="py-2.5"><p class="flex justify-between gap-3"><span class="min-w-0 break-words">{{ Display::date($row->day) }} · {{ $row->machineLabel() }}@if ($row->note) · {{ $row->note }}@endif</span><span class="shrink-0 font-medium">{{ $row->timeText() }}</span></p>
                    @if ($manages)<details><summary class="cursor-pointer text-rose-700">{{ __('con_costs.machines.undo') }}</summary><form method="POST" action="{{ route('panel.con_costs.machines.undo', $row) }}" class="mt-1 flex items-end gap-2">@csrf<input type="text" name="reason" class="input" maxlength="200" required aria-label="{{ __('con_costs.fields.reason') }}" placeholder="{{ __('con_costs.fields.reason') }}"><button type="submit" class="btn-secondary">{{ __('con_costs.machines.undo') }}</button></form></details>@endif</li>@endforeach</ul>@error('reason')<p class="error">{{ $message }}</p>@enderror</section>
        @endif
    @else
        <section class="card max-w-2xl">@if ($rows === [])<p class="text-sm text-gray-600">{{ __('con_costs.lines_none') }}</p>
            @else<ul class="divide-y divide-gray-100 text-sm">@foreach ($rows as $r)<li class="flex justify-between gap-3 py-2"><span class="min-w-0 break-words">{{ $r['name'] }}</span><span class="shrink-0 font-semibold tabular-nums">{{ Money::signed($r['paisa']) }}</span></li>@endforeach<li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('con_costs.total') }}</span><span class="tabular-nums">{{ Money::signed(array_sum(array_column($rows, 'paisa'))) }}</span></li></ul>@endif</section>
    @endif
    @include('con_materials::partials.formats', ['url' => fn (string $f) => $here(['export' => $f])])
</x-layouts.panel>
