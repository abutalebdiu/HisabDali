{{-- M82.05 Bills of a day and the orders that wait for one (/panel/rest_bills). Needs $bills, $day, $today, $words, $sums, $back, $waiting. Added by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\RestBills\Support\BillList; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rest_bills.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rest_bills.title') }}</h1>
        <div class="flex flex-wrap gap-2 text-sm">
            @allowed('service.restaurant.report.view')<a href="{{ route('panel.rest_day.index', ['day' => $day]) }}" class="btn-secondary">{{ __('rest_bills.day_sheet') }}</a>@endallowed
            @allowed('service.restaurant.bill.manage')<a href="{{ route('panel.rest_settings.edit') }}" class="btn-secondary">{{ __('rest_settings.title') }}</a>@endallowed
        </div>
    </div>

    @if ($waiting->isNotEmpty())
        <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('rest_bills.waiting') }}</h2>
            <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($waiting as $order)
                    <li><a href="{{ route('panel.rest_bills.create', $order) }}" class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 px-3 py-3 hover:border-emerald-400"><span class="min-w-0"><span class="block font-semibold">{{ $order->place() }}</span><span class="block text-xs text-gray-600">{{ __('rest_bills.order_no', ['n' => $order->tokenText()]) }}@if ($order->waiter) · {{ $order->waiter->name }}@endif</span></span><span class="shrink-0 font-semibold">{{ Money::show($order->owedPaisa()) }}</span></a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <form method="GET" action="{{ route('panel.rest_bills.index') }}" class="card mb-4 grid gap-2 !p-3 sm:grid-cols-4" role="search">
        <input type="date" name="day" value="{{ $day }}" max="{{ $today }}" class="input" aria-label="{{ __('rest_bills.day') }}">
        <input type="search" name="q" value="{{ $words }}" maxlength="40" class="input sm:col-span-2" placeholder="{{ __('rest_bills.search') }}" aria-label="{{ __('rest_bills.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($words === '')<p class="mb-2 text-sm text-gray-700">{{ __('rest_bills.day_sums', ['n' => Display::number($sums['bills']), 'total' => Money::show($sums['total'])]) }}@if ($sums['owed'] > 0) · {{ __('rest_bills.day_owed', ['sum' => Money::show($sums['owed'])]) }}@endif</p>@endif

    @if ($bills->isEmpty())
        <p class="card text-gray-600">{{ __($words === '' ? 'rest_bills.none' : 'ui.no_match') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($bills as $bill)
                <li><a href="{{ route('panel.rest_bills.show', $bill) }}" @class(['flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50', 'opacity-60' => ! $bill->stands])>
                    <span class="min-w-0"><span class="block font-medium">{{ $bill->place() }}@if ($bill->part > 1) · {{ __('rest_bills.part', ['n' => Display::number($bill->part)]) }}@endif</span>
                        <span class="block text-xs text-gray-600">{{ Display::digits($bill->number()) }} · {{ Display::digits($bill->created_at->timezone('Asia/Dhaka')->format('H:i')) }}@if ($words !== '') · {{ Display::date($bill->day) }}@endif @if ($bill->waiter) · {{ $bill->waiter->name }}@endif</span></span>
                    <span class="shrink-0 text-right"><span class="block font-semibold">{{ Money::show((int) $bill->voucher->total_paisa) }}</span>
                        <span class="block text-xs text-gray-600">@if (! $bill->stands){{ __('rest_bills.undone') }}@else{{ implode(', ', array_keys(BillList::payments($bill))) }}@if ($bill->voucher->due_paisa > 0) <span class="text-amber-800">{{ __('rest_bills.owed_of', ['sum' => Money::show((int) $bill->voucher->due_paisa), 'name' => $bill->voucher->party?->name]) }}</span>@endif @if (isset($back[(string) $bill->voucher_id])) <span class="text-amber-800">{{ __('rest_bills.back', ['sum' => Money::show($back[(string) $bill->voucher_id])]) }}</span>@endif @endif</span></span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $bills->links() }}</div>
    @endif
</x-layouts.panel>
