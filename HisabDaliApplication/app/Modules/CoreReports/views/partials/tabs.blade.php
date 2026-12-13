{{--
    M23.02 The tabs of PG-A57 / PG-W19: মজুদ · বিক্রি · খরচ · বাকি. Added by hand.
    Include: @include('core_reports::partials.tabs', ['entry' => $entry])
    A tab shows only when the reader may open that report (ReportAccess::canView);
    the period goes along so a tab keeps the chosen period.
--}}
@php
    use App\Modules\Reports\Support\ReportAccess;
    use App\Modules\Reports\Support\ReportRegistry;
    use App\Support\Access\CurrentBusiness;

    $biz = CurrentBusiness::get();
    $me = auth()->user();
    $tabs = [];
    foreach (['stock' => 'core.report.stock', 'sales' => 'core.report.sales', 'expense' => 'core.report.expense', 'dues' => 'core.report.dues_ageing'] as $tab => $key) {
        $e = ReportRegistry::find($key);
        if ($e && $biz && $me && ReportAccess::canView($biz, $me, $e) && \Illuminate\Support\Facades\Route::has('panel.reports.'.$tab)) {
            $tabs[$tab] = $e['key'];
        }
    }
@endphp
@if (count($tabs) > 1 && in_array($entry['key'], $tabs, true))
    <nav class="flex gap-1 overflow-x-auto border-b border-gray-200 mb-3" aria-label="{{ __('core_reports.tabs_label') }}">
        @foreach ($tabs as $tab => $key)
            <a href="{{ route('panel.reports.'.$tab, $period->query()) }}"
               @class([
                   'shrink-0 px-3 py-2 text-sm border-b-2 -mb-px',
                   'border-emerald-600 text-emerald-800 font-medium' => $key === $entry['key'],
                   'border-transparent text-gray-600 hover:text-gray-800' => $key !== $entry['key'],
               ])
               @if ($key === $entry['key']) aria-current="page" @endif>{{ __('core_reports.tabs.'.$tab) }}</a>
        @endforeach
    </nav>
@endif
