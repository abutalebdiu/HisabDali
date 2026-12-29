{{-- M74.05 What each batch leaves over (/panel/coaching_profit). Needs what CoachingProfitController gives. Added by hand (batch 44). --}}
@php use App\Modules\CoachingCosts\Support\BatchProfit; use App\Modules\Ledger\Support\Money; $w = fn (string $k, array $v = []) => __('coaching_profit.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    @include('coaching_costs::partials.nav', ['at' => 'profit'])
    @php ob_start(); @endphp
        <div><label for="f_share" class="label">{{ $w('share_title') }}</label><select id="f_share" name="share" class="input">@foreach (BatchProfit::SHARE as $one)<option value="{{ $one }}" @selected($f['share'] === $one)>{{ $w('share.'.$one) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <dl class="card mb-3 grid max-w-3xl grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        @foreach (array_filter(['in' => $f['all']['fees'] + $f['all']['income'], 'pay' => $f['pay'] ? $f['all']['pay'] : null, 'cost' => $f['all']['cost'], 'left' => $f['pay'] ? $f['all']['left'] : null], is_int(...)) as $k => $paisa)<div><dt class="text-gray-600">{{ $w('all.'.$k) }}</dt><dd @class(['text-lg font-semibold tabular-nums', 'text-rose-700' => $paisa < 0])>{{ Money::signed($paisa) }}</dd></div>@endforeach
    </dl>
    @unless ($f['pay'])<p class="mb-3 max-w-3xl rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('no_pay') }}</p>@endunless
    @if ($f['share'] !== 'no')<p class="mb-3 max-w-3xl text-sm text-gray-700">{{ $f['unshared'] ? $w('unshared.'.$f['share']) : $w('shared.'.$f['share'], ['sum' => Money::signed($f['common'])]) }}</p>@endif
    @include('reports::partials.table', ['money' => true, 'empty' => $w('none')])

    @if ($f['heads'] !== [])<section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-4 font-semibold">{{ $w('none_title') }}</h2><p class="px-4 text-sm text-gray-600">{{ $w('none_help') }}</p>
        <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($f['heads'] as $h)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $h['name'] }}<span class="block text-xs text-gray-600">{{ $w($h['in'] ? 'came' : 'went') }}</span></span><span class="shrink-0 tabular-nums">{{ Money::signed($h['paisa']) }}</span></li>@endforeach</ul>
        @if ($mayCosts)<p class="border-t border-gray-100 px-4 py-3 text-sm print:hidden"><a href="{{ route('panel.coaching_costs.index', ['month' => $period->to->format('Y-m')]) }}" class="underline">{{ $w('to_costs') }}</a></p>@endif</section>@endif
    <p class="help max-w-3xl">{{ $w('note') }}</p>
</x-layouts.panel>
