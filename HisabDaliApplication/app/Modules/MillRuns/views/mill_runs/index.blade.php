{{-- M61.01 What was dried and milled by day, and what is planned. Needs $runs, $outs, $period, $kind, $maund, $planned, $goods, $mayWrite, $formKey, $today. Added by hand (batch 37). --}}
@php use App\Modules\MillRuns\Models\MillRun; use App\Modules\MillRuns\Support\Kilos; use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display; $keep = $period->query(); $bad = $errors->getBag('plan'); @endphp
<x-layouts.panel :title="__('mill_runs.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('mill_runs.title') }}</h1>
    @include('mill_runs::partials.nav', ['at' => 'runs'])
    @if ($mayWrite)<p class="mb-4 flex flex-wrap gap-2"><a href="{{ route('panel.mill_runs.create', ['kind' => 'mill']) }}" class="btn-primary">{{ __('mill_runs.new.mill') }}</a><a href="{{ route('panel.mill_runs.create', ['kind' => 'dry']) }}" class="btn-secondary">{{ __('mill_runs.new.dry') }}</a></p>@endif

    @if ($planned->isNotEmpty())
        <section class="card mb-4 max-w-3xl !p-0" aria-label="{{ __('mill_runs.plan.title') }}"><h2 class="px-4 pt-3 font-semibold">{{ __('mill_runs.plan.title') }}</h2><ul class="divide-y divide-gray-100">
            @foreach ($planned as $p)
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"><span><span class="font-medium">{{ Display::date($p->day) }} · {{ __('mill_runs.kinds.'.$p->kind) }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$p->item?->name, Kilos::text(Num::parse((string) $p->qty, Num::QTY), $maund), $p->note])) }}</span></span>
                    @if ($mayWrite)<span class="flex gap-2"><a class="btn-secondary" href="{{ route('panel.mill_runs.create', ['run' => $p->getKey()]) }}">{{ __('mill_runs.plan.done') }}</a><form method="POST" action="{{ route('panel.mill_runs.drop', $p) }}">@csrf<button type="submit" class="btn-link">{{ __('mill_runs.plan.drop') }}</button></form></span>@endif</li>
            @endforeach
        </ul></section>
    @endif
    @if ($mayWrite && $goods !== [])
        <details class="card mb-4 max-w-3xl" @if ($bad->any()) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __('mill_runs.plan.new') }}</summary>
            <p class="help">{{ __('mill_runs.plan.help') }}</p>
            @foreach ($bad->all() as $message)<p class="error">{{ $message }}</p>@endforeach
            <form method="POST" action="{{ route('panel.mill_runs.plan') }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $formKey }}">
                @include('dairy_cows::partials.radios', ['name' => 'kind', 'label' => __('mill_runs.fields.kind'), 'options' => (array) __('mill_runs.kinds'), 'value' => 'dry', 'required' => true])
                <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('mill_runs.fields.plan_day')" :value="$today" :min="$today" required /><x-form.select name="item_id" :label="__('mill_runs.fields.item_id')" :options="$goods" :value="count($goods) === 1 ? array_key_first($goods) : null" required />
                    <x-form.number name="maunds" :label="__('mill_runs.fields.maunds')" :decimals="3" /><x-form.number name="kilos" :label="__('mill_runs.fields.kilos')" :decimals="3" /></div>
                <x-form.text name="note" :label="__('mill_runs.fields.note')" maxlength="200" />
                <button type="submit" class="btn-secondary">{{ __('mill_runs.plan.save') }}</button>
            </form></details>
    @endif

    @include('mill_runs::partials.period', ['url' => route('panel.mill_runs.index'), 'keep' => array_filter(['kind' => $kind])])
    <p class="mb-3 flex flex-wrap gap-2 text-sm">@foreach (['' => __('mill_runs.both')] + (array) __('mill_runs.kinds') as $k => $word)<a href="{{ route('panel.mill_runs.index', $keep + array_filter(['kind' => $k])) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => (string) $kind === $k, 'border-gray-200 bg-white text-gray-600' => (string) $kind !== $k])>{{ $word }}</a>@endforeach</p>
    @if ($runs->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('mill_runs.none_then') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($runs as $run)
                @php $o = $outs[(string) $run->getKey()] ?? ['in' => 0, 'out' => 0, 'lines' => []]; $gone = ! $run->isDone(); $main = $o['lines'][0] ?? null; @endphp
                <li><a href="{{ route('panel.mill_runs.show', $run) }}" @class(['flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50', 'text-gray-500' => $gone])>
                    <span class="min-w-0"><span class="font-medium">{{ Display::date($run->day) }} · {{ __('mill_runs.kinds.'.$run->kind) }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$run->item?->name, Kilos::text(Num::parse((string) $run->qty, Num::QTY), $maund), $gone ? __('mill_runs.undone') : null])) }}</span></span>
                    @if (! $gone && $main)<span class="shrink-0 text-right"><span class="font-semibold">{{ $run->kind === MillRun::MILL ? Kilos::kg($main['qty']) : Kilos::text($main['qty'], $maund) }}</span><span class="block text-sm text-gray-600">{{ $main['name'] }} · {{ Kilos::pctText(Kilos::pct($main['qty'], $o['in'])) }}</span></span>@endif
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $runs->links() }}</div>
        <p class="mt-4 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.mill_runs.print', ['what' => 'runs'] + $keep) }}">{{ __('mill_runs.paper.print') }}</a>@if (Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.mill_runs.export', ['what' => 'runs'] + $keep) }}">{{ __('mill_runs.paper.excel') }}</a>@endif</p>
    @endif
</x-layouts.panel>
