{{-- M84.03 Income and profit of a garage (/panel/garage_report?by=…). Needs what GarageReportController::index gives. Added by hand (batch 47). --}}
@php use App\Modules\GarageReports\Controllers\GarageReportController; use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('garage_bills::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('garage_report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (GarageReportController::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('garage_report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @if (! $period->error)
        <div class="mt-3 max-w-5xl">
            @include('reports::partials.table', ['money' => true, 'links' => array_filter(array_column($rows, 'url')), 'empty' => __('garage_report.none')])
            <div class="mt-3 max-w-3xl space-y-1 text-sm text-gray-600">
                @if ($sums !== null)
                    @if ($sums['discount'] > 0)<p>{{ __('garage_report.discount', ['sum' => Money::show($sums['discount'])]) }}</p>@endif
                    @if ($pay && $sums['counted'] > 0)<p>{{ __('garage_report.counted', ['sum' => Money::show($sums['counted'])]) }}</p>@endif
                @endif
                <p>{{ __('garage_report.help.'.$by) }}</p>
                @unless ($pay)<p>{{ __('garage_report.no_pay') }}</p>@endunless
            </div>
        </div>
    @endif
</x-layouts.panel>
