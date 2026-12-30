{{-- M82.05 Rows of a printed table, above the total: food, less, service charge, VAT. Needs $look (BillLook::of or Bills::quote), $money (paisa => text), $lang. Used by our receipt, the receipt of the counter and the memo. Added by hand (batch 46). --}}
<tr class="totals"><td>{{ __('rest_bills.food', [], $lang) }}</td><td class="num">{{ $money($look['food']) }}</td></tr>
@if ($look['less'] > 0)<tr><td>{{ __('rest_bills.less', [], $lang) }}</td><td class="num">{{ $money($look['less']) }}</td></tr>@endif
@if ($look['service'] > 0)<tr><td>{{ __('rest_bills.service', [], $lang) }}</td><td class="num">{{ $money($look['service']) }}</td></tr>@endif
@if ($look['vat'] > 0)<tr><td>{{ __($look['inside'] ? 'rest_bills.vat_inside' : 'rest_bills.vat', [], $lang) }}</td><td class="num">{{ $money($look['vat']) }}</td></tr>@endif
