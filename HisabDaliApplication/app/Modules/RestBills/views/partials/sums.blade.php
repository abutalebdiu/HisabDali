{{-- M82.05 Food, less, service charge, VAT, total. $sum: food, less, service, service_text, vat, inside, total. Added by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<dl class="grid grid-cols-2 gap-x-4 gap-y-1">
    <dt>{{ __('rest_bills.food') }}</dt><dd class="text-right">{{ Money::show($sum['food']) }}</dd>
    @if ($sum['less'] > 0)<dt>{{ __('rest_bills.less') }}</dt><dd class="text-right">− {{ Money::show($sum['less']) }}</dd>@endif
    @if ($sum['service'] > 0)<dt>{{ __('rest_bills.service') }}@if (! empty($sum['service_text'])) <span class="text-sm text-gray-600">({{ $sum['service_text'] }})</span>@endif</dt><dd class="text-right">{{ Money::show($sum['service']) }}</dd>@endif
    @if ($sum['vat'] > 0)<dt>{{ __($sum['inside'] ? 'rest_bills.vat_inside' : 'rest_bills.vat') }}</dt><dd class="text-right">{{ Money::show($sum['vat']) }}</dd>@endif
    <dt class="text-lg font-semibold">{{ __('rest_bills.total') }}</dt><dd class="text-right text-lg font-semibold">{{ Money::show($sum['total']) }}</dd>
</dl>
