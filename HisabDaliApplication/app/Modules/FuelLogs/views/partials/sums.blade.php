{{-- M40.02 How much and for how much: what is in the books, what drivers paid themselves, what is still to be settled. Needs $sums (FuelSheets::sums()). Added by hand (batch 25). --}}
@php use App\Modules\FuelLogs\Support\FuelSheets; use App\Modules\Ledger\Support\Money; @endphp
@if ($sums['count'] > 0)
    <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('fuel_logs.columns.qty') }}</dt><dd class="font-semibold sm:text-lg">{{ FuelSheets::quantities($sums['qty']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('fuel_logs.columns.sum') }}</dt><dd class="font-semibold sm:text-lg">{{ Money::show($sums['paisa']) }}</dd></div>
        @if ($sums['booked'] !== $sums['paisa'])<div class="card !p-3"><dt class="text-gray-600">{{ __('fuel_logs.columns.booked') }}</dt><dd class="font-semibold sm:text-lg">{{ Money::show($sums['booked']) }}</dd></div>@endif
        @if ($sums['driver'] > 0)<div class="card !p-3"><dt class="text-gray-600">{{ __('fuel_logs.columns.driver_paid') }}</dt><dd class="font-semibold sm:text-lg">{{ Money::show($sums['driver']) }}</dd></div>@endif
        @if ($sums['open'] > 0)<div class="card !p-3"><dt class="text-gray-600">{{ __('fuel_logs.columns.open') }}</dt><dd class="font-semibold text-amber-800 sm:text-lg">{{ Money::show($sums['open']) }}</dd></div>@endif
    </dl>
@endif
