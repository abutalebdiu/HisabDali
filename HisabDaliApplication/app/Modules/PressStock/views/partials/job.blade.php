{{-- M46.04 On the page of a job: paper reckoned and used, and what the job cost (only for who may see the cost of an estimate). Needs $job. Added by hand (batch 29). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PressStock\Support\JobCost; use App\Modules\PressStock\Support\PackQty; use App\Modules\PressStock\Support\PaperStock; use App\Modules\PressStock\Support\PaperUse; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $paperBusiness = CurrentBusiness::get(); $beside = PaperStock::beside($paperBusiness, $job); $lastUses = PaperUse::query($paperBusiness)->where('job_id', $job->getKey())->with(['lines.item.baseUnit', 'lines.item.packUnit'])->orderByDesc('no')->limit(5)->get();
    $jobCost = JobCost::sees() ? JobCost::of($paperBusiness, [$job])[(string) $job->getKey()] : null; $sheetText = fn ($r, $n) => $r['item'] ? PackQty::text($r['item'], $n) : __('press_rates.sheets', ['n' => Display::number(intdiv($n, 1000))]);
@endphp
<section id="paper" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('press_stock.job.title') }}</h2>
    @if ($beside !== [])
        <ul class="mt-1 divide-y divide-gray-100">@foreach ($beside as $r)<li class="py-2"><p class="font-medium">{{ $r['name'] }}</p><p class="text-sm">@if ($r['own']){{ __('press_stock.job.own') }}@if ($r['plan']) · @endif @endif @if ($r['plan'] !== null)<span class="mr-3">{{ __('press_stock.job.plan') }}: {{ $sheetText($r, $r['plan']) }}</span>@endif @if ($r['item'])<span class="mr-3">{{ __('press_stock.job.used') }}: <strong>{{ $sheetText($r, $r['used']) }}</strong></span>@if ($r['spoilt'] > 0)<span>{{ __('press_stock.uses.spoilt', ['qty' => $sheetText($r, $r['spoilt'])]) }}</span>@endif @elseif (! $r['own'])<span class="text-gray-600">{{ __('press_stock.job.no_item') }}</span>@endif</p></li>@endforeach</ul>
    @elseif ($lastUses->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('press_stock.job.none') }}</p>@endif
    @if ($lastUses->isNotEmpty())<ul class="mt-2 divide-y divide-gray-100 border-t border-gray-100">@foreach ($lastUses as $use)@include('press_stock::partials.use_row', ['with_job' => false, 'sees' => PaperStock::seesValue()])@endforeach</ul>@endif
    @if ($job->state !== 'cancelled')@allowed('service.press.stock.record')<p class="mt-3"><a href="{{ route('panel.press_stock.uses.create', ['job' => $job->getKey()]) }}" class="btn-secondary">{{ __('press_stock.use_button') }}</a></p>@endallowed @endif
</section>
@if ($jobCost)
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('press_stock.cost.title') }}</h2>
        <table class="mt-1 w-full text-sm"><thead><tr class="text-gray-600"><th class="py-1 text-left font-normal"></th>@if ($jobCost['plan'])<th class="py-1 text-right font-normal">{{ __('press_stock.cost.reckoned') }}</th>@endif<th class="py-1 text-right font-normal">{{ __('press_stock.cost.real') }}</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach (['paper' => 'paper', 'outside' => 'finish', 'other' => 'rest', 'cost' => 'cost'] as $k => $p)<tr @class(['font-semibold' => $k === 'cost'])><td class="py-1.5">{{ __('press_stock.cost.rows.'.$k) }}</td>@if ($jobCost['plan'])<td class="py-1.5 text-right tabular-nums">{{ Money::show($jobCost['plan'][$p]) }}</td>@endif<td class="py-1.5 text-right tabular-nums">{{ Money::signed($jobCost[$k]) }}</td></tr>@endforeach
            </tbody></table>
        <dl class="mt-2 border-t border-gray-200 pt-2 text-sm">
            <div class="flex justify-between gap-3 py-1"><dt>{{ __('press_stock.cost.price') }}</dt><dd class="tabular-nums">{{ $jobCost['price'] === null ? __('press_rates.not_written') : Money::show($jobCost['price']) }}</dd></div>
            @if ($jobCost['left'] !== null && $job->state !== 'cancelled')<div class="flex justify-between gap-3 py-1 font-semibold"><dt>{{ __('press_stock.cost.left') }}</dt><dd @class(['tabular-nums', 'text-red-700' => $jobCost['left'] < 0])>{{ Money::signed($jobCost['left']) }}</dd></div>@endif
        </dl>
        <p class="help">{{ __('press_stock.cost.not_in') }}@if ($jobCost['plan'] && $jobCost['plan_qty'] !== $job->quantity) {{ __('press_stock.cost.other_qty', ['n' => Display::quantity($jobCost['plan_qty'])]) }}@endif</p>
        @allowed('core.ledger.expense.create')<p class="mt-2 text-sm"><a href="{{ route('panel.expenses.create', ['operation' => $job->operation_id]) }}" class="underline">{{ __('press_stock.cost.expense') }}</a></p>@endallowed
    </section>
@endif
