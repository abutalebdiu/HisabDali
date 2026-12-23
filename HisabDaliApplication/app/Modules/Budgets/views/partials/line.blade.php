{{-- M23.07 One line of the budget with its bar: $l (Sheet line), $url (the entries behind it, or null), $strong. Added by hand (batch 23). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $bar = ['ok' => 'bg-emerald-600', 'first' => 'bg-amber-500', 'second' => 'bg-red-600'][$l['state']];
    $ink = ['ok' => 'text-gray-700', 'first' => 'text-amber-700', 'second' => 'text-red-700'][$l['state']];
@endphp
<div class="flex items-baseline justify-between gap-3">
    <p @class(['min-w-0 break-words', 'font-semibold' => $strong ?? false, 'font-medium' => ! ($strong ?? false)])>
        @if ($url)<a href="{{ $url }}" class="hover:underline">{{ $l['label'] }}</a>@else{{ $l['label'] }}@endif
    </p>
    <p class="shrink-0 font-semibold {{ $ink }}">{{ Display::number($l['percent']) }}%</p>
</div>
<div class="mt-1 h-2.5 overflow-hidden rounded-full bg-gray-100" role="img" aria-label="{{ __('budgets.bar', ['percent' => Display::number($l['percent'])]) }}">
    <div class="h-full {{ $bar }}" style="width: {{ min(100, $l['percent']) }}%"></div>
</div>
<p class="mt-1 text-sm text-gray-600">{{ __('budgets.used_of', ['used' => Money::signed($l['used']), 'limit' => Money::show($l['limit'])]) }}
    · <span class="{{ $l['left'] < 0 ? 'text-red-700 font-medium' : '' }}">{{ __($l['left'] < 0 ? 'budgets.too_much' : 'budgets.left', ['amount' => Money::show(abs($l['left']))]) }}</span></p>
@if ($l['likely'] !== null && $l['likely'] > $l['used'])
    <p class="text-xs {{ $l['likely'] > $l['limit'] ? 'text-amber-700' : 'text-gray-500' }}">{{ __('budgets.likely', ['amount' => Money::show($l['likely'])]) }}</p>
@endif
