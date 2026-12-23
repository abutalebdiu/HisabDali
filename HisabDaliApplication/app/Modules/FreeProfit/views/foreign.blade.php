{{-- M47.06 Money from abroad for the tax adviser (/panel/free_profit/foreign). Needs $entry, $period, $report, $columns, $rows, $totals, $links, $settings, $mayNote, $today. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProfit\Support\ForeignReport; use App\Support\Display; use Carbon\CarbonImmutable;
    $f = fn (string $k) => __('free_profit.adviser.fields.'.$k); $months = array_map(ForeignReport::monthCells(...), $report['months']); $said = filled($settings['adviser_words']);
    $sum = $months === [] ? null : ForeignReport::monthCells(['by_currency' => $report['by_currency'], 'paisa' => $report['paisa'], 'tax' => $report['tax'], 'incentive' => $report['incentive'], 'missing' => $report['missing']]);
@endphp
<x-layouts.panel :title="__('free_profit.foreign.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_profit.index') }}" class="btn-link !px-0">← {{ __('free_profit.title') }}</a></p>
    @include('reports::partials.frame', ['filters' => '', 'keep' => []])
    <div class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="note"><p>{{ __('free_profit.foreign.no_word') }}</p><p class="mt-1">{{ __('free_profit.foreign.keep') }} {{ __('free_profit.foreign.wallet_only') }}</p></div>
    @if ($report['missing'] > 0)<p class="mb-3 text-sm font-medium text-amber-800">{{ __('free_profit.foreign.missing_line', ['n' => Display::number($report['missing'])]) }}</p>@endif
    <h2 class="mb-2 font-semibold">{{ __('free_profit.foreign.each') }}</h2>
    @include('reports::partials.table', ['money' => true, 'empty' => __('free_profit.foreign.none')])
    @if ($months !== [])<h2 class="mb-2 mt-5 font-semibold">{{ __('free_profit.foreign.by_month') }}</h2>@include('reports::partials.table', ['columns' => ForeignReport::monthColumns(), 'rows' => $months, 'totals' => $sum, 'links' => [], 'money' => true])@endif
    @if ($said || $mayNote)<section class="card mt-4 max-w-3xl" id="adviser"><h2 class="font-semibold">{{ __('free_profit.adviser.title') }}</h2><p class="help">{{ __('free_profit.adviser.help') }}</p>
        @if ($said)<p class="mt-2 whitespace-pre-line text-sm">{{ $settings['adviser_words'] }}</p><p class="text-xs text-gray-600">{{ __('free_profit.adviser.said', ['name' => $settings['adviser_name'], 'date' => Display::date(CarbonImmutable::parse($settings['adviser_on']))]) }}</p>@endif
        @if ($mayNote)<details class="mt-2" @if ($errors->hasAny(['adviser_words', 'adviser_name', 'adviser_on'])) open @endif><summary class="cursor-pointer py-1 text-sm font-medium text-emerald-800">{{ __('free_profit.adviser.write') }}</summary>
            <form method="POST" action="{{ route('panel.free_profit.adviser') }}" class="mt-2 grid gap-3 sm:grid-cols-2" novalidate>@csrf @method('PUT')<div class="sm:col-span-2"><x-form.textarea name="adviser_words" :label="$f('adviser_words')" :value="$settings['adviser_words']" rows="3" maxlength="1000" /></div><x-form.text name="adviser_name" :label="$f('adviser_name')" :value="$settings['adviser_name']" maxlength="100" /><x-form.date name="adviser_on" :label="$f('adviser_on')" :value="$settings['adviser_on']" :max="$today" />
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div></form></details>@endif</section>@endif
</x-layouts.panel>
