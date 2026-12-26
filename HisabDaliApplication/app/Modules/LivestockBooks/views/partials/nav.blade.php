{{-- M30.02 Links between the pages of money and the animals. Needs $at (books, trades). A poultry or dairy farm without M30 sees the tabs of its own farm here (batch 35). Added by hand (batch 25). --}}
@php use App\Modules\Reports\Support\ModuleSwitch; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; @endphp
@if (! ModuleSwitch::on(CurrentBusiness::get(), 'M30') && ModuleSwitch::on(CurrentBusiness::get(), 'agri.livestock'))
    @include('care_plans::partials.farm', ['at' => $at === 'trades' && (ModuleSwitch::on(CurrentBusiness::get(), 'M58') || ModuleSwitch::on(CurrentBusiness::get(), 'M59')) ? 'sales' : null])
    @if ($at === 'trades' && ModuleSwitch::on(CurrentBusiness::get(), 'M58'))@include('milk_rounds::partials.links', ['at' => 'trades'])@endif
@else
@php $may = ['books' => Access::allows('agri.livestock.profit.view'), 'trades' => true]; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('livestock_books.title') }}">
    @foreach (['books' => ['panel.livestock_books.index', __('livestock_books.title')], 'trades' => ['panel.livestock_books.trades.index', __('livestock_books.trades_title')]] as $go => [$route, $label])
        @if ($may[$go])<a href="{{ route($route) }}" @if ($go === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $go === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $go !== $at])>{{ $label }}</a>@endif
    @endforeach
    @if (Access::allows('agri.livestock.unit.view') && Route::has('panel.livestock.index'))<a href="{{ route('panel.livestock.index') }}" class="rounded-full border border-gray-200 bg-white px-3 py-1 text-gray-600 hover:bg-gray-50">{{ __('livestock_books.to_units') }}</a>@endif
</nav>
@endif
