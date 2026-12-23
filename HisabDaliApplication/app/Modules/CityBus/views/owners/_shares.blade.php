{{-- M40.03 The shares and the fee of one row of terms. Needs $terms with owners.party. Added by hand (batch 26). --}}
@php use App\Modules\CityBus\Support\Owners; use App\Modules\Ledger\Support\Money; @endphp
<ul class="text-sm">@foreach ($terms->owners as $o)<li class="flex justify-between gap-3 py-0.5"><span>{{ $o->name() }}</span><span class="font-medium">{{ Owners::percent($o->percent_bp) }}</span></li>@endforeach</ul>
@if ($terms->fee_kind === 'day')<p class="text-xs text-gray-600">{{ __('bus_shares.fee_day_line', ['amount' => Money::show($terms->fee_paisa)]) }}</p>@elseif ($terms->fee_kind === 'percent')<p class="text-xs text-gray-600">{{ __('bus_shares.fee_percent_line', ['percent' => Owners::percent($terms->fee_bp)]) }}</p>@endif
@if ($terms->note)<p class="text-xs text-gray-600">{{ $terms->note }}</p>@endif
