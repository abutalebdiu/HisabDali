{{-- M30.02 Links between the pages of animals. Needs $at (now, daily, records). A poultry or dairy farm without M30 sees the tabs of its own farm here (batch 35). Added by hand (batch 25). --}}
@php use App\Modules\Reports\Support\ModuleSwitch; use App\Support\Access\CurrentBusiness; @endphp
@if (! ModuleSwitch::on(CurrentBusiness::get(), 'M30') && ModuleSwitch::on(CurrentBusiness::get(), 'agri.livestock'))
    @include('care_plans::partials.farm', ['at' => null])
@else
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('livestock.title') }}">
    @foreach (['now' => ['panel.livestock.index', __('livestock.now_list'), 'agri.livestock.unit.view'], 'daily' => ['panel.livestock.daily.create', __('livestock.daily'), 'agri.livestock.record.create'], 'records' => ['panel.livestock.records.index', __('livestock.records_title'), 'agri.livestock.unit.view'], 'books' => ['panel.livestock_books.index', __('livestock.to_buy_sell'), 'agri.livestock.profit.view']] as $tab => [$route, $label, $right])
        @if (Route::has($route) && \App\Support\Access\Access::allows($right))
            <a href="{{ route($route) }}" @if ($tab === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $tab === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $tab !== $at])>{{ $label }}</a>
        @endif
    @endforeach
</nav>
@endif
