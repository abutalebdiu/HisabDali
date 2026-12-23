{{-- M38.06 What the driver owes, in the words of the own page. Needs $balance (paisa). Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
@if ($balance === 0)<p class="mt-1 text-xl font-bold text-emerald-700">{{ __('driver_account.square') }}</p>@else<p class="mt-1 text-sm text-gray-600">{{ __('driver_account.'.($balance > 0 ? 'owe' : 'ahead')) }}</p><p @class(['text-2xl font-bold', 'text-rose-700' => $balance > 0, 'text-sky-700' => $balance < 0])>{{ Money::show($balance) }}</p>@endif
