{{-- The amount of a dues row with its side, or the advance label (MSG-M13.04-06, -07). Expects $row. --}}
@php use App\Modules\Ledger\Support\Money; @endphp
@if ($row['advance'])
    <span class="text-sm">{{ __($row['side'] === 'pay' ? 'dues.advance_received' : 'dues.advance_given', ['amount' => Money::show($row['amount'])]) }}</span>
@else
    <span @class(['font-semibold', 'text-emerald-700' => $row['side'] === 'receive', 'text-rose-700' => $row['side'] === 'pay'])>{{ Money::show($row['amount']) }}</span>
@endif
