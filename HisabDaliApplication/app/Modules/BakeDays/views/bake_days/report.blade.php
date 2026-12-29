{{-- M67.02 Made, sold, came back, wasted, left: by good, or one good day by day. Needs $r (DayReport::goods), $period. Added by hand (batch 40). --}}
@php use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display; $keep = $period->query() + array_filter(['item' => $r['item']?->item_id]); $q = fn (int $milli) => ($milli < 0 ? '−' : '').Display::quantity(Num::format(abs($milli), 3)); $cols = ['start', 'made', 'sale', 'sale_back', 'waste', 'other', 'end']; @endphp
<x-layouts.panel :title="__('bake_days.report.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('bake_days.report.title') }}@if ($r['item']): {{ $r['item']->item->name }}@endif</h1>
    @include('bake_goods::partials.nav', ['at' => 'report'])
    @include('bake_goods::partials.period', ['url' => route('panel.bake_days.report'), 'keep' => array_filter(['item' => $r['item']?->item_id])])
    @if ($r['goods']->isNotEmpty())
        <form method="GET" action="{{ route('panel.bake_days.report') }}" class="mb-4 flex max-w-xl flex-wrap items-end gap-2">@foreach ($period->query() as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <div class="min-w-48"><label class="label" for="item">{{ __('bake_days.report.one') }}</label><select id="item" name="item" class="input"><option value="">{{ __('bake_days.report.by_good') }}</option>@foreach ($r['goods'] as $g)<option value="{{ $g->item_id }}" @selected($r['item']?->is($g))>{{ $g->item->name }}</option>@endforeach</select></div><button type="submit" class="btn-secondary">{{ __('bake_days.show') }}</button></form>
    @endif
    @if ($r['rows'] === [])<p class="card max-w-xl text-gray-600">{{ __('bake_days.report.none') }}</p>
    @else
        <div class="card overflow-x-auto !p-0"><table class="table"><thead><tr><th>{{ __('bake_days.columns.'.($r['item'] ? 'day' : 'name')) }}</th>@foreach ($cols as $c)<th class="text-right">{{ __('bake_days.columns.'.$c) }}</th>@endforeach</tr></thead><tbody>
            @foreach ($r['rows'] as $x)<tr><td>@if ($r['item']){{ $x['name'] }}@else<a class="underline decoration-gray-300" href="{{ route('panel.bake_days.report', $period->query() + ['item' => $x['key']]) }}">{{ $x['name'] }}</a> <span class="text-gray-600">({{ $x['unit'] }})</span>@endif</td>@foreach ($cols as $c)<td @class(['text-right', 'font-semibold' => $c === 'end', 'text-red-700' => $c === 'end' && $x['f'][$c] < 0])>{{ $x['f'][$c] === 0 && $c !== 'end' ? '' : $q($x['f'][$c]) }}</td>@endforeach</tr>@endforeach
        </tbody></table></div>
        <p class="help mt-3 max-w-3xl">{{ __('bake_days.report.help') }} {{ __('bake_days.other_help') }}</p>
        <p class="mt-4 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.bake_days.print', ['what' => 'report'] + $keep) }}">{{ __('bake_batches.paper.print') }}</a>@if (Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.bake_days.export', ['what' => 'report'] + $keep) }}">{{ __('bake_batches.paper.excel') }}</a>@endif</p>
    @endif
</x-layouts.panel>
