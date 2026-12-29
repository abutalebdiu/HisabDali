{{-- M70.04 What a cost is made of, line by line. Needs $c (a row of ProductCosts). Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<dl class="divide-y divide-gray-100 text-sm">
    @foreach (['materials', 'waste', 'wages', 'open', 'others', 'shared'] as $k)@if ($c[$k] !== 0 || in_array($k, ['materials', 'wages', 'others'], true))<div class="flex justify-between gap-3 py-1.5"><dt>{{ __('factory_costs.parts.'.$k) }}</dt><dd class="tabular-nums">{{ Money::signed($c[$k]) }}</dd></div>@endif @endforeach
    <div class="flex justify-between gap-3 py-1.5 font-semibold"><dt>{{ __('factory_costs.parts.total') }}</dt><dd class="tabular-nums">{{ Money::signed($c['total']) }}</dd></div>
</dl>
@if ($c['unrated'] > 0)<p class="mt-1 text-sm text-amber-800">{{ __('factory_costs.unrated', ['n' => Display::number($c['unrated'])]) }}</p>@endif
