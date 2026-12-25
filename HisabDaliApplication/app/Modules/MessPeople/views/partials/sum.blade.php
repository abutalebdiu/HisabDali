{{-- M54.01 What somebody gets or owes in one line. Needs $sum (paisa, above 0 = gets). Added by hand (batch 33). --}}
@php $sum = (int) ($sum ?? 0); @endphp
<span @class(['font-medium', 'text-emerald-800' => $sum > 0, 'text-amber-800' => $sum < 0, 'text-gray-600' => $sum === 0])>{{ $sum === 0 ? __('mess_people.members.settled') : __('mess_people.members.'.($sum > 0 ? 'gets' : 'owes'), ['sum' => \App\Modules\Ledger\Support\Money::show(abs($sum))]) }}</span>
