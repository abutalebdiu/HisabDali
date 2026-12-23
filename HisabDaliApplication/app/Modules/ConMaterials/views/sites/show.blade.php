{{-- M45.04 One site (/panel/con_materials/sites/{id}): how much was used today first, then the count from the start and the latest entries. Needs $project, $rows, $there, $units, $sees, $figures, $papers, $writes, $buys, $today, $key, $formats. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness; $business = CurrentBusiness::get(); $text = fn ($item, $n) => StockQty::text($item, Num::format($n, 3), $business); $id = (string) $project->getKey(); @endphp
<x-layouts.panel :title="$project->name.' · '.__('con_materials.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_materials.index') }}" class="btn-link !px-0">← {{ __('con_materials.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $project->name }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $project->party?->name }} · {{ $project->stateLabel() }}@allowed('service.contractor.project.view') · <a href="{{ route('panel.con_projects.show', $project) }}" class="underline">{{ __('con_materials.sites.project') }}</a>@endallowed</p>
    @if ($project->isOver())<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('con_materials.sites.over', ['state' => $project->stateLabel()]) }}</p>@endif

    @if ($writes)
        <div class="mb-4 flex flex-wrap gap-2">
            @if ($project->isOpen())<a href="{{ route('panel.con_materials.create', ['kind' => 'send', 'project' => $id]) }}" class="btn-primary">{{ __('con_materials.send') }}</a>@endif
            @if ($there !== [])
                <a href="{{ route('panel.con_materials.create', ['kind' => 'back', 'project' => $id]) }}" class="btn-secondary">{{ __('con_materials.back') }}</a>
                <a href="{{ route('panel.con_materials.create', ['kind' => 'move', 'project' => $id]) }}" class="btn-secondary">{{ __('con_materials.move') }}</a>
                @if ($project->isOpen())<a href="{{ route('panel.con_materials.count', $project) }}" class="btn-secondary">{{ __('con_materials.count') }}</a>@endif
            @endif
        </div>
    @endif

    <div class="grid items-start gap-4 lg:grid-cols-2">
        <section class="card" id="use" aria-labelledby="use-title">
            @if ($there === [])<h2 id="use-title" class="font-semibold">{{ __('con_materials.sites.empty') }}</h2>
            @elseif ($writes && $project->isOpen())
                <h2 id="use-title" class="text-lg font-semibold">{{ __('con_materials.sites.used_today') }}</h2>
                <p class="mb-2 text-sm text-gray-600">{{ __('con_materials.sites.used_help') }}</p>
                <form method="POST" action="{{ route('panel.con_materials.use', $project) }}" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
                    @foreach (['rows', 'form', 'project_id'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
                    @include('con_materials::partials.item_rows', ['list' => array_map(fn ($r) => ['item' => $r['item'], 'text' => __('con_materials.sites.there', ['qty' => $text($r['item'], $r['now'])])], $there)])
                    <div class="mt-3 grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('con_materials.fields.day')" :value="$today" :max="$today" required /><x-form.text name="note" :label="__('con_materials.fields.note')" maxlength="200" /></div>
                    <button type="submit" class="btn-primary mt-4 w-full justify-center !py-3 text-base sm:w-auto">{{ __('con_materials.sites.save_use') }}</button>
                </form>
            @else
                <h2 id="use-title" class="font-semibold">{{ __('con_materials.figures.on_site') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($there as $r)<li class="flex justify-between gap-3 py-1.5"><span>{{ $r['item']->name }}</span><span class="tabular-nums">{{ $text($r['item'], $r['now']) }}</span></li>@endforeach</ul>
            @endif
            @if ($project->isOpen())
                @if ($buys)<form method="POST" action="{{ route('panel.con_materials.buy', $project) }}" class="mt-3 border-t border-gray-100 pt-3">@csrf<button type="submit" class="btn-secondary">{{ __('con_materials.sites.buy') }}</button><p class="help">{{ __('con_materials.sites.bought') }}</p></form>@endif
                @allowed('service.contractor.cost.create')<p class="help"><a href="{{ route('panel.con_costs.create', ['project' => $id, 'kind' => 'material']) }}" class="underline">{{ __('con_materials.sites.direct') }}</a></p>@endallowed
            @endif
        </section>

        <section class="card" aria-labelledby="all-title">
            <h2 id="all-title" class="font-semibold">{{ __('con_materials.sites.all_time') }}</h2>
            @if ($figures)<dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">@foreach ($figures as $k => $paisa)@continue($k === 'lost' && $paisa === 0)<div><dt class="text-gray-600">{{ __('con_materials.figures.'.$k) }}</dt><dd class="font-semibold tabular-nums">{{ Money::signed($paisa) }}</dd></div>@endforeach</dl>@endif
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($rows as $r)
                    <li class="py-2"><p class="flex items-start justify-between gap-3"><a href="{{ route('panel.con_materials.register', [$project, $r['item']]) }}" class="min-w-0 break-words font-medium hover:underline">{{ $r['item']->name }}</a><span class="shrink-0 font-semibold tabular-nums">{{ $text($r['item'], $r['now']) }}@if ($sees)<span class="block text-right text-xs font-normal text-gray-600">{{ Money::signed($r['value']) }}</span>@endif</span></p>
                        <p class="text-gray-600">@foreach (['came', 'back', 'used', 'missing'] as $k)@if ($r[$k] !== 0)<span class="mr-3 inline-block">{{ __('con_materials.columns.'.$k) }} {{ $text($r['item'], $r[$k]) }}</span>@endif @endforeach</p></li>
                @endforeach
            </ul>
            @include('con_materials::partials.formats', ['url' => fn (string $f) => route('panel.con_materials.site', ['project' => $id, 'export' => $f])])
        </section>
    </div>

    @if ($papers->isNotEmpty())
        <section class="mt-4" aria-labelledby="latest-title"><h2 id="latest-title" class="mb-2 flex items-baseline justify-between gap-3 font-semibold"><span>{{ __('con_materials.sites.latest') }}</span><a href="{{ route('panel.con_materials.papers.index', ['project' => $id]) }}" class="text-sm font-normal underline">{{ __('con_materials.sites.all_papers') }}</a></h2>@include('con_materials::partials.paper_rows')</section>
    @endif
</x-layouts.panel>
