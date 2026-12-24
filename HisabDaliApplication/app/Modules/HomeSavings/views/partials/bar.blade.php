{{-- M52.03 How far a goal has come. Needs $goal (Savings::goal()), $held. Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; $part = min(100, intdiv(max(0, $held) * 100, $goal['target'])); @endphp
<span class="mt-2 block h-2 overflow-hidden rounded-full bg-gray-200" aria-hidden="true"><span class="block h-2 rounded-full bg-emerald-600" style="width: {{ $part }}%"></span></span>
<span class="mt-1 block text-sm">{{ __('home_savings.target_line', ['target' => Money::show($goal['target']), 'held' => Money::show(max(0, $held))]) }}@if ($goal['missing'] > 0) {{ __('home_savings.missing', ['sum' => Money::show($goal['missing'])]) }}@endif</span>
