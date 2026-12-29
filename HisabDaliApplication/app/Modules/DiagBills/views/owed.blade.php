{{-- M77.02 Bills with something owed, by day (/panel/diag_bills/owed). Needs $bills, $paid, $names, $total. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $day = null; @endphp
<x-layouts.panel :title="__('diag_bills.nav.owed')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('diag_bills.nav.owed') }}</h1>
    @include('diag_bills::partials.nav', ['at' => 'owed'])
    @if ($bills->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('diag_bills.owed_none') }}</p>@else
        <p class="mb-3 max-w-2xl text-lg font-semibold">{{ __('diag_bills.owed_line', ['n' => Display::number($total['n']), 'sum' => Money::show($total['paisa'])]) }}</p>
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($bills as $bill)@if ($day !== $bill->day->toDateString()) @php $day = $bill->day->toDateString(); @endphp<li class="bg-gray-50 px-4 py-1.5 text-sm font-semibold text-gray-700">{{ Display::date($bill->day) }}</li>@endif @include('diag_bills::partials.row')@endforeach</ul>
        <div class="mt-4 max-w-2xl">{{ $bills->links() }}</div>
    @endif
    <p class="help max-w-2xl">{{ __('diag_bills.cash_basis') }}</p>
</x-layouts.panel>
