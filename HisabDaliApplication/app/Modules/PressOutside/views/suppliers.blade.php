{{-- M46.05 Who does work for the press, and what is owed (/panel/press_outside/suppliers). Needs $rows, $owed (party id => paisa on 2010). Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('press_outside.nav.suppliers')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_outside.nav.suppliers') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('press_outside.suppliers.intro') }}</p>
    @include('press_outside::partials.nav', ['at' => 'suppliers'])
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('press_outside.none_yet') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($rows as $row)
                @php $sum = $owed[(string) $row->party_id] ?? 0; @endphp
                <li class="flex items-start justify-between gap-3 px-4 py-3"><span class="min-w-0"><a href="{{ route('panel.press_outside.index', ['party' => $row->party_id]) }}" class="font-medium hover:underline">{{ $row->name }}</a><span class="block text-xs text-gray-600">{{ __('press_outside.suppliers.n', ['out' => Display::number($row->still_out), 'bill' => Display::number($row->to_bill)]) }}</span>
                        @if ($row->to_bill > 0)<a href="{{ route('panel.press_outside.bills.create', ['party' => $row->party_id]) }}" class="text-sm underline">{{ __('press_outside.bill.write') }}</a>@endif</span>
                    <span class="shrink-0 text-right"><span class="block text-xs text-gray-600">{{ __('press_outside.suppliers.'.($sum > 0 ? 'owed' : ($sum < 0 ? 'ahead' : 'even'))) }}</span>@if ($sum !== 0)<span class="block font-semibold tabular-nums">{{ Money::show(abs($sum)) }}</span>@endif
                        @if ($sum > 0)@allowed('core.purchase.supplier_payment.create')<a href="{{ route('panel.supplier_payments.create', ['party' => $row->party_id]) }}" class="btn-secondary mt-1 !px-3 !py-1">{{ __('press_outside.suppliers.pay') }}</a>@endallowed @endif</span></li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
