{{-- M49.05 On the page of a voucher: the year that was shared, or the receipt of what a member got. Needs $voucher. Added by hand (batch 31). --}}
@allowed('community.association.profit.view')
    @php $profitShare = $voucher->voucher_type === 'coop_profit' ? \App\Modules\CoopProfit\Support\ProfitKeeper::share($voucher) : null; @endphp
    <p class="mb-4 mt-2 text-sm">@if ($profitShare)<a href="{{ route('panel.coop_profit.show', $profitShare->starts_on->toDateString()) }}" class="underline">{{ __('coop_profit.title') }}: {{ __('coop_profit.year', ['year' => \App\Support\Display::digits($profitShare->year_name)]) }}</a>@elseif ($voucher->voucher_type === 'coop_profit_pay')<a href="{{ route('panel.coop_profit.receipt', $voucher) }}" class="underline">{{ __('coop_profit.receipt.title') }}</a>@endif</p>
@endallowed
