{{-- M46.02 The figures of an estimate: what stands on a sheet, and for each quantity sheets, costs (only with $cost) and the price. $edit = with boxes to write over them. Needs $result, $edit, $cost. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PressEstimates\Support\EstimateForm; use App\Modules\PressRates\Support\PressWords; use App\Support\Display;
    $g = fn (string $k) => __('press_estimates.figures.'.$k); $many = count($result['parts']) > 1; $n = fn ($x) => $x === null ? null : Display::number($x);
    $pc = fn ($bp) => $bp === null ? null : Display::digits(PressWords::plain(number_format($bp / 100, 2, '.', '')));
    $taka = fn (?int $p) => $p === null ? null : ($edit ? Display::digits(PressWords::box($p)) : Money::show($p));
@endphp
@if ($result['missing'] !== [])
    <section class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="status"><p class="font-semibold">{{ __('press_estimates.missing_title') }}</p>
        <ul class="mt-1 list-disc space-y-1 pl-5">@foreach (EstimateForm::missing($result['missing']) as $one)<li>{{ $one['text'] }}@if ($one['url']) <a href="{{ $one['url'] }}" class="font-medium underline" @if ($edit) target="_blank" rel="noopener" @endif>{{ __('press_rates.write') }}</a>@endif</li>@endforeach</ul>
        @unless (\App\Support\Access\Access::allows('service.press.rate.manage'))<p class="mt-2">{{ __('press_estimates.missing_ask') }}</p>@endunless
    </section>
@endif
@if ($edit)<h2 class="font-semibold">{{ __('press_estimates.sections.result') }}</h2><p class="help !mt-0">{{ __('press_estimates.help.typed') }}</p>@endif
<div @class(['grid gap-4', 'md:grid-cols-2' => $many])>
    @foreach ($result['parts'] as $key => $part)
        <section class="card text-sm">@if ($many)<h3 class="font-semibold">{{ __('press_estimates.parts.'.$key) }}</h3>@endif
            @if ($part['across'])<p class="mb-1 text-gray-600">{{ __('press_estimates.layout', ['w' => PressWords::mil($part['sheet_w']), 'h' => PressWords::mil($part['sheet_h']), 'a' => $n($part['across']), 'b' => $n($part['down'])]) }}</p>@endif
            <div class="divide-y divide-gray-100">
                @foreach (['ups' => 'ups', 'cuts' => 'cuts', 'plates' => 'plates', 'setup' => 'setup', 'waste_bp' => 'waste'] as $at => $box)
                    @include('press_estimates::partials.box', ['name' => "typed[parts][$key][$box]", 'label' => $g($box), 'auto' => $box === 'waste' ? $pc($part['auto'][$at] ?? null) : $n($part['auto'][$at] ?? null), 'value' => $box === 'waste' ? $pc($part[$at]) : $n($part[$at]), 'isTyped' => in_array($at, $part['typed'], true), 'say' => null])
                @endforeach
            </div>
        </section>
    @endforeach
</div>
<div @class(['grid gap-4', 'md:grid-cols-2' => count($result['options']) === 2, 'md:grid-cols-3' => count($result['options']) > 2])>
    @foreach ($result['options'] as $i => $option)
        <section class="card text-sm" aria-labelledby="q{{ $i }}"><h3 id="q{{ $i }}" class="text-base font-semibold">{{ __('press_estimates.pieces', ['n' => $n($option['qty'])]) }}</h3>
            <div class="mt-1 divide-y divide-gray-100">
                @foreach ($option['sheets'] as $key => $sheet)
                    @php $of = $many ? ', '.__('press_estimates.parts.'.$key) : ''; @endphp
                    @include('press_estimates::partials.box', ['name' => "typed[q][$i][sheets][$key]", 'label' => $g('sheets').$of, 'auto' => $n($sheet['full_auto']), 'value' => $n($sheet['full']), 'isTyped' => $sheet['full_typed'], 'say' => $sheet['all'] === null ? null : EstimateForm::reams($sheet['full']).' · '.$g('print_sheets').' '.$n($sheet['all']).', '.__('press_estimates.of_waste', ['n' => $n($sheet['waste'])])])
                    @include('press_estimates::partials.box', ['name' => "typed[q][$i][impressions][$key]", 'label' => $g('impressions').$of, 'auto' => $n($sheet['impressions_auto']), 'value' => $n($sheet['impressions']), 'isTyped' => $sheet['impressions_typed'], 'say' => null])
                @endforeach
            </div>
            @if ($cost)
                <h4 class="mt-3 font-semibold">{{ __('press_estimates.cost_title') }}</h4>
                <div class="divide-y divide-gray-100">
                    @foreach ($option['costs'] as $line)
                        @include('press_estimates::partials.box', ['edit' => $edit && preg_match('/^(design|carriage|own_)/', $line['key']) !== 1, 'name' => "typed[q][$i][cost][{$line['key']}]", 'label' => EstimateForm::lineName($line, $many), 'auto' => $taka($line['auto']), 'value' => $taka($line['paisa']), 'isTyped' => $line['typed'], 'say' => null])
                    @endforeach
                    <div class="flex justify-between gap-3 py-1.5 font-semibold"><span>{{ $g('cost') }}</span><span class="tabular-nums">{{ $option['cost'] === null ? '?' : Money::show($option['cost']) }}</span></div>
                    <div class="flex justify-between gap-3 py-1.5"><span>{{ $g('profit') }}@if ($option['profit_bp'] !== null && ! $option['price_typed']) ({{ $pc($option['profit_bp']) }}%)@endif</span><span class="tabular-nums">{{ $option['profit'] === null ? '?' : Money::signed($option['profit']) }}</span></div>
                </div>
            @endif
            <div class="mt-2 rounded-lg bg-emerald-50 px-3 py-2">
                @if ($cost && $edit)@include('press_estimates::partials.box', ['name' => "typed[q][$i][price]", 'label' => $g('price'), 'auto' => $taka($option['price_auto']), 'value' => null, 'isTyped' => $option['price_typed'], 'say' => null])@endif
                <p class="flex justify-between gap-3 text-base font-semibold"><span>{{ $g('price') }}@if ($cost && ! $edit && $option['price_typed']) <span class="rounded bg-amber-100 px-1.5 py-0.5 text-xs font-normal text-amber-900">{{ __('press_estimates.typed') }}</span>@endif</span><span class="tabular-nums">{{ $option['price'] === null ? '?' : Money::show($option['price']) }}</span></p>
                @if ($option['price'] !== null)
                    <p class="flex justify-between gap-3"><span>{{ $g('each') }}</span><span class="tabular-nums">{{ $option['each'] * $option['qty'] === $option['price'] ? Money::show($option['each']) : __('press_estimates.about', ['sum' => Money::show($option['each'])]) }}</span></p>
                    @if (($option['vat'] ?? 0) > 0)<p class="flex justify-between gap-3"><span>{{ $g('vat') }}</span><span class="tabular-nums">{{ Money::show($option['vat']) }}</span></p><p class="flex justify-between gap-3"><span>{{ $g('with_vat') }}</span><span class="tabular-nums">{{ Money::show($option['price'] + $option['vat']) }}</span></p>@endif
                @endif
            </div>
        </section>
    @endforeach
</div>
