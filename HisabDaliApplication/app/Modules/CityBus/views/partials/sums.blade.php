{{-- M40.03 The sums of a sheet. Needs $s (SheetMath::of). Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<dl class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
    <div><dt class="text-xs text-gray-500">{{ __('city_bus.sums.tickets') }}</dt><dd class="font-medium">{{ Money::signed($s['tickets']) }}</dd></div>
    <div><dt class="text-xs text-gray-500">{{ __('city_bus.sums.costs') }}</dt><dd>{{ Money::signed($s['costs']) }}</dd></div>
    <div><dt class="text-xs text-gray-500">{{ __('city_bus.sums.expected') }}</dt><dd>{{ Money::signed($s['expected']) }}</dd></div>
    <div><dt class="text-xs text-gray-500">{{ __('city_bus.sums.handed') }}</dt><dd class="font-medium">{{ $s['handed'] === null ? '—' : Money::signed($s['handed']) }}</dd></div>
</dl>
@if ($s['diff'] !== null)
    <p class="mt-1 text-sm">@if ($s['diff'] < 0)<span class="font-medium text-amber-800">{{ __('city_bus.sums.short') }}: {{ Money::show($s['diff']) }}</span>@elseif ($s['diff'] > 0)<span class="font-medium text-sky-700">{{ __($s['expected'] < 0 ? 'city_bus.sums.own' : 'city_bus.sums.over') }}: {{ Money::show($s['diff']) }}</span>@else<span class="font-medium text-emerald-700">{{ __('city_bus.sums.exact') }}</span>@endif</p>
@endif
