{{--
    M70.03, M71.03, M72.03 On the page of an order or a season: who did what, with the way to write more. Sums only for who may see the wages of this trade.
    Needs $operation (Operation), $trade. Optional: $open (false: nothing more is written, the order is closed). Added by hand (batch 42).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\WorkWages\Models\WorkEntry; use App\Modules\WorkWages\Support\Entries; use App\Modules\WorkWages\Support\Trades; use App\Support\Access\Access; use App\Support\Display;
    $wt = Trades::get($trade); $wb = \App\Support\Access\CurrentBusiness::get(); $sees = Access::allows($wt['area'].'.wage.view'); $sets = Access::allows($wt['area'].'.wage.manage');
    $did = Entries::query($wb, $trade)->where('operation_id', $operation->getKey())->with(['party:id,name', 'item.baseUnit'])->orderByDesc('day')->orderByDesc('created_at')->limit(100)->get();
    $sum = $sees ? Entries::byOperation($wb, [(string) $operation->getKey()])[(string) $operation->getKey()] : null;
@endphp
<section class="card mb-4 max-w-3xl text-sm"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="text-base font-semibold">{{ __('work_wages.of.title') }}</h2>
    @if (($open ?? true) && ($sets || Access::allows($wt['record'])))<a href="{{ route($wt['route'].'work', ['order' => $operation->getKey()]) }}" class="btn-secondary">{{ __('work_wages.of.write') }}</a>@endif</div>
    @if ($did->isEmpty())<p class="mt-1 text-gray-600">{{ __('work_wages.of.none') }}</p>@endif
    <ul class="divide-y divide-gray-100">@foreach ($did as $e)<li class="flex flex-wrap items-center justify-between gap-3 py-1.5"><span class="min-w-0"><span class="font-medium">{{ $e->party?->name }}</span> · {{ $e->label() }} <span class="tabular-nums">{{ $e->howMuch() }}</span> <span class="text-gray-500">· {{ Display::date($e->day) }}</span></span>
        @if ($sees)<span class="shrink-0 tabular-nums">@if ($e->amount_paisa !== null){{ $e->amount_paisa === 0 ? __('work_wages.by_day') : Money::signed($e->amount_paisa) }}@elseif ($e->kind === WorkEntry::JOB && $sets)@include('work_wages::partials.agree', ['entry' => $e, 'base' => $wt['route']])@else<span class="text-amber-900">{{ __('work_wages.'.($e->kind === WorkEntry::JOB ? 'no_sum' : 'no_rate')) }}</span>@endif</span>@endif</li>@endforeach</ul>
    @if ($sum !== null && ($sum['reckoned'] || $sum['open'] || $sum['unrated']))
        <dl class="mt-2 space-y-1 border-t border-gray-200 pt-2"><div class="flex justify-between"><dt>{{ __('work_wages.of.reckoned') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($sum['reckoned']) }}</dd></div>
            @if ($sum['open'])<div class="flex justify-between"><dt>{{ __('work_wages.of.open') }}</dt><dd class="tabular-nums">{{ Money::show($sum['open']) }}</dd></div>@endif</dl>
        @if ($sum['unrated'])<p class="mt-1 text-amber-900">{{ __('work_wages.of.unrated', ['n' => Display::number($sum['unrated'])]) }}</p>@endif
    @endif
</section>
