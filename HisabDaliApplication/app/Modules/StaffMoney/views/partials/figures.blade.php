{{-- M79.09 Owed and out of one employee, big. Needs $owed, $out, $mine (bool). Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; $k = $mine ? 'staff_money.mine.' : 'staff_money.'; @endphp
<div class="mb-4 grid max-w-2xl gap-3 sm:grid-cols-2">
    <div class="card"><p class="text-sm text-gray-500">{{ __($k.($owed < 0 ? 'overpaid' : 'owed')) }}</p><p @class(['text-2xl font-bold', 'text-emerald-700' => $owed > 0, 'text-rose-700' => $owed < 0])>{{ Money::show($owed) }}</p></div>
    <div class="card"><p class="text-sm text-gray-500">{{ __($k.'out') }}</p><p @class(['text-2xl font-bold', 'text-amber-700' => $out > 0])>{{ Money::signed($out) }}</p></div>
</div>
