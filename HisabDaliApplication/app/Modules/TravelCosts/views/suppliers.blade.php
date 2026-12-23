{{-- M44.05 Who the costs of groups were bought from (/panel/travel_costs/suppliers). Needs $rows, $owed (party id => paisa on 2010). Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('travel_costs.nav.suppliers')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('travel_costs.nav.suppliers') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('travel_costs.suppliers.intro') }}</p>
    @include('travel_costs::partials.nav', ['at' => 'suppliers'])
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('travel_costs.suppliers.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($rows as $row)
                @php $sum = $owed[(string) $row->id] ?? 0; @endphp
                <li class="flex items-start justify-between gap-3 px-4 py-3"><span class="min-w-0"><span class="font-medium">{{ $row->name }}</span><span class="block text-xs text-gray-600">{{ __('travel_costs.suppliers.n', ['n' => Display::number($row->n), 'groups' => Display::number($row->groups)]) }}</span></span>
                    <span class="shrink-0 text-right"><span class="block text-xs text-gray-600">{{ __('travel_costs.suppliers.'.($sum > 0 ? 'owed' : ($sum < 0 ? 'ahead' : 'even'))) }}</span>@if ($sum !== 0)<span class="block font-semibold tabular-nums">{{ Money::show(abs($sum)) }}</span>@endif
                        @if ($sum > 0)@allowed('core.purchase.supplier_payment.create')<a href="{{ route('panel.supplier_payments.create', ['party' => $row->id]) }}" class="btn-secondary mt-1 !px-3 !py-1">{{ __('travel_costs.suppliers.pay') }}</a>@endallowed @endif</span></li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
