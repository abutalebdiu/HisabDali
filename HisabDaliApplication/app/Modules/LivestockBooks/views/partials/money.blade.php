{{-- M30.02 Cost, sales, what is left; then each cost by itself. Needs $sum (UnitMoney row), $still. Added by hand (batch 25). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\LivestockBooks\Support\UnitMoney; $parts = array_filter(array_intersect_key($sum, array_flip([...UnitMoney::COSTS, ...UnitMoney::INCOMES]))); @endphp
<dl class="mb-2 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
    <div class="card !p-3"><dt class="text-gray-600">{{ __('livestock_books.columns.cost') }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::signed($sum['cost']) }}</dd></div>
    <div class="card !p-3"><dt class="text-gray-600">{{ __('livestock_books.columns.income') }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::signed($sum['income']) }}</dd></div>
    <div class="card !p-3"><dt class="text-gray-600">{{ __($sum['left'] >= 0 ? 'livestock_books.columns.left' : ($still !== '' ? 'livestock_books.spent_so_far' : 'livestock_books.short_by')) }}</dt><dd @class(['text-base font-semibold sm:text-xl', 'text-red-700' => $sum['left'] < 0 && $still === '', 'text-emerald-700' => $sum['left'] >= 0 && $still === ''])>{{ Money::show(abs($sum['left'])) }}</dd></div>
</dl>
@if ($parts !== [])<p class="mb-2 text-sm text-gray-600">@foreach ($parts as $part => $paisa){{ __('livestock_books.columns.'.$part) }} {{ Money::signed($paisa) }}@if (! $loop->last) · @endif @endforeach</p>@endif
@if ($still !== '')<p class="card mb-3 !p-3 text-sm text-amber-900" role="note">{{ __('livestock_books.still_there', ['list' => $still]) }}</p>@endif
