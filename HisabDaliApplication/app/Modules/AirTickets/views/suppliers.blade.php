{{-- M44.04 Whom tickets are bought from (/panel/air_tickets/suppliers): what is owed or lies with each. Needs $rows, $owed (party id => paisa on 2010). Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('air_tickets.suppliers.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('air_tickets.suppliers.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('air_tickets.suppliers.intro') }}</p>
    @include('air_tickets::partials.nav', ['at' => 'suppliers'])
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('air_tickets.suppliers.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($rows as $row)
                @php $sum = $owed[(string) $row->id] ?? 0; @endphp
                <li><a href="{{ route('panel.air_tickets.supplier', $row->id) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="font-medium">{{ $row->name }}</span><span class="block text-xs text-gray-600">{{ __('air_tickets.suppliers.tickets', ['n' => Display::number($row->tickets)]) }}@if ($row->unmatched > 0) · {{ __('air_tickets.suppliers.unmatched', ['n' => Display::number($row->unmatched)]) }}@endif</span></span>
                    <span class="shrink-0 text-right"><span class="block text-xs text-gray-600">{{ __('air_tickets.suppliers.'.($sum > 0 ? 'owed' : ($sum < 0 ? 'ahead' : 'even'))) }}</span>@if ($sum !== 0)<span class="block font-semibold tabular-nums">{{ Money::show(abs($sum)) }}</span>@endif</span></a></li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
