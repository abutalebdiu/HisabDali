{{-- M72.02 Costs of a season: buttons, sums by kind, each entry. Needs $options (seasons), $season, $kind, $lots, $lot, $costs (page), $f (KilnCosts::season), $may, $photos. Added by hand (batch 42). --}}
@php
    use App\Models\VoucherLine; use App\Modules\BrickCosts\Support\Costs; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $me = (string) auth()->id(); $op = $season?->operation_id;
@endphp
<x-layouts.panel :title="__('brick_costs.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('brick_costs.title') }}</h1>
    @include('brick_seasons::partials.nav', ['at' => 'costs'])
    @if ($season === null)@include('brick_costs::partials.no_season')
    @else
        @if ($may && $season->state !== 'cancelled')
            <div class="mb-4 grid max-w-3xl grid-cols-2 gap-2 sm:grid-cols-4">@foreach (array_keys(Costs::KINDS) as $k)<a href="{{ route('panel.brick_costs.create', ['season' => $op, 'kind' => $k]) }}" class="card !p-3 text-center text-sm font-medium hover:border-emerald-400">+ {{ __('brick_costs.kinds.'.$k) }}</a>@endforeach
                <a href="{{ route('panel.brick_costs.use', ['season' => $op]) }}" class="card !p-3 text-center text-sm font-medium text-emerald-800 hover:border-emerald-400">{{ __('brick_costs.use.title') }}</a></div>
        @endif
        <form method="GET" action="{{ route('panel.brick_costs.index') }}" class="mb-4 grid max-w-3xl grid-cols-2 items-end gap-2 sm:grid-cols-4">
            <x-form.select name="season" :label="__('brick_costs.fields.season')" :options="$options" :value="$op" />
            <div><label for="kind" class="label">{{ __('brick_costs.fields.kind') }}</label><select id="kind" name="kind" class="input"><option value="">{{ __('brick_costs.every') }}</option>@foreach (array_keys(Costs::KINDS) as $k)<option value="{{ $k }}" @selected($kind === $k)>{{ __('brick_costs.kinds.'.$k) }}</option>@endforeach</select></div>
            @if ($lots !== [])<div><label for="lot" class="label">{{ __('brick_costs.fields.lot') }}</label><select id="lot" name="lot" class="input"><option value="">{{ __('brick_costs.every_lot') }}</option>@foreach ($lots as $id => $name)<option value="{{ $id }}" @selected($lot === (string) $id)>{{ $name }}</option>@endforeach</select></div>@endif
            <button type="submit" class="btn-secondary justify-center">{{ __('brick_costs.show') }}</button>
        </form>
        @if ($f['total'] !== 0)
            <section class="card mb-4 max-w-3xl text-sm"><p class="flex justify-between text-lg font-semibold"><span>{{ __('brick_costs.total') }}, {{ $season->name }}</span><span>{{ Money::signed($f['total']) }}</span></p>
                <dl class="mt-1 divide-y divide-gray-100">@foreach (array_filter($f['kinds']) as $k => $paisa)<div class="flex justify-between py-1.5"><dt>{{ __('brick_costs.kinds.'.$k) }}</dt><dd>{{ Money::signed($paisa) }}</dd></div>@endforeach</dl>
                @if ($f['elsewhere'] !== 0)<p class="help">{{ __('brick_costs.elsewhere', ['sum' => Money::signed($f['elsewhere'])]) }}</p>@endif
                <p class="mt-1"><a class="underline" href="{{ route('panel.brick_costs.report', ['season' => $op]) }}">{{ __('brick_costs.report.title') }}</a></p></section>
        @endif
        @if ($costs->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('brick_costs.none.costs') }}</p>
        @else
            <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($costs as $v)
                @php $use = $v->voucher_type === 'brick_use'; $mark = (array) $v->metaValue('brick_cost'); $count = $use ? $v->lines->where('line_kind', VoucherLine::ITEM)->map(fn ($l) => $l->item?->name.' '.Display::quantity($l->qty).' '.(app()->getLocale() === 'en' ? $l->unit?->name_en : $l->unit?->name_bn))->implode(', ') : Costs::counted($v); @endphp
                <li class="px-4 py-3"><div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ $use ? __('brick_costs.used_label') : __('brick_costs.kinds.'.($mark['kind'] ?? 'other')) }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([Display::date($v->voucher_date), $lots[$mark['lot'] ?? ''] ?? null, $v->party?->name, $v->notes])) }}</span>@if ($count)<span class="block text-gray-600">{{ $count }}</span>@endif</span>
                    <span class="shrink-0 text-right"><span class="text-base font-semibold">{{ Money::show((int) $v->total_paisa) }}</span>@if (! $use && (int) $v->due_paisa > 0)<span class="block text-amber-800">{{ __('brick_costs.owed') }}</span>@endif</span></div>
                    <div class="mt-1 flex flex-wrap gap-x-5">@if (isset($photos[(string) $v->id]))<a class="underline" href="{{ route('panel.brick_costs.photo', $v) }}" target="_blank" rel="noopener">{{ __('brick_costs.fields.photo') }}</a>@endif
                        @if (Costs::mayUndo($v, $me))<details><summary class="cursor-pointer text-red-700">{{ __('brick_costs.undo') }}</summary><form method="POST" action="{{ route('panel.brick_costs.undo', $v) }}" class="mt-2 space-y-2">@csrf<div class="flex flex-wrap gap-3">@foreach (Costs::WHY as $i => $why)<label class="flex min-h-9 items-center gap-2"><input type="radio" name="why" value="{{ $why }}" @checked($i === 0)> {{ __('brick_costs.reasons.'.$why) }}</label>@endforeach</div><button type="submit" class="btn-danger">{{ __('brick_costs.undo') }}</button></form></details>@endif</div></li>
            @endforeach</ul><div class="mt-3 max-w-3xl">{{ $costs->links() }}</div>
        @endif
        <p class="help mt-4 max-w-3xl">{{ __('brick_costs.help.one_way') }}</p><p class="help max-w-3xl">{{ __('brick_costs.help.wages') }}</p>
    @endif
</x-layouts.panel>
