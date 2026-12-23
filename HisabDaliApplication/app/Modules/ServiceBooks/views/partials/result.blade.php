{{-- M81.11 Income, cost and profit of one job, from the books. Needs $r (ServiceMoney::results of it, or null), $share (what HisabDali gets). Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; $r ??= ['income' => 0, 'cost' => 0, 'profit' => 0]; $left = $r['profit'] - $share; @endphp
<dl class="grid grid-cols-3 gap-2 text-sm">
    @foreach (['income', 'cost', 'profit'] as $k)<div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-600">{{ __('service_books.cards.'.$k) }}</dt><dd class="font-semibold break-words">@if ($r[$k] < 0)− @endif{{ Money::show($r[$k]) }}</dd></div>@endforeach
</dl>
@if ($share > 0)<p class="mt-1 text-xs text-gray-600">{{ __('service_books.cards.after_share', ['share' => Money::show($share), 'left' => ($left < 0 ? '− ' : '').Money::show($left)]) }}</p>@endif
