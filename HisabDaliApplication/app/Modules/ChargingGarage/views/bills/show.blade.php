{{-- M40.04 The bill of one vehicle for a month. Needs $bill, $owes. Added by hand (batch 26). --}}
@php
    use App\Modules\Budgets\Support\Months; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $rows = array_filter(['month' => Months::label($bill->month()), 'nights' => Display::number($bill->nights), 'price' => Money::show($bill->price_paisa), 'less' => $bill->less_paisa > 0 ? Money::show($bill->less_paisa) : null, 'reason' => $bill->reason]);
@endphp
<x-layouts.panel :title="$bill->vehicle->name">
    <a href="{{ route('panel.charging.bills', ['month' => $bill->month()]) }}" class="btn-link !px-0">← {{ __('charging.nav.bills') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl"><a href="{{ route('panel.charging.vehicles.show', $bill->vehicle) }}" class="hover:underline">{{ $bill->vehicle->name }}</a></h1>
    <p class="mb-4 text-sm text-gray-600">{{ $bill->party->name }}@if ($bill->creator) · {{ __('charging.by', ['name' => $bill->creator->name]) }}@endif</p>
    @if ($bill->isUndone())<p class="card mb-4 text-sm text-red-700" role="status">{{ __('charging.undone', ['day' => Display::date($bill->undone_at->setTimezone('Asia/Dhaka')), 'name' => '', 'reason' => $bill->undo_reason]) }}</p>@endif
    <section class="card mb-4 max-w-2xl" aria-label="{{ __('charging.nav.bills') }}"><dl class="divide-y divide-gray-100 text-sm">@foreach ($rows as $key => $value)<div class="flex justify-between gap-3 py-2"><dt class="text-gray-600">{{ __('charging.about.'.$key) }}</dt><dd class="text-right font-medium">{{ $value }}</dd></div>@endforeach</dl></section>
    @include('charging_garage::partials.money', ['row' => $bill, 'receipt' => route('panel.charging.bills.receipt', $bill)])
    @if (! $bill->isUndone() && Access::allows('transport.charging.log.reverse'))@include('charging_garage::partials.undo', ['action' => route('panel.charging.bills.undo', $bill), 'help' => __('charging.help.undo_bill')])@endif
</x-layouts.panel>
