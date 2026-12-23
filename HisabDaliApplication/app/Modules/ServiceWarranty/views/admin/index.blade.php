{{-- M81.13 Sums HisabDali decided for buyers of services (/admin/service_compensations), those to be paid first. Needs $rows, $state, $counts. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; $c = fn (string $key) => __('service_warranty.comp.'.$key); @endphp
<x-layouts.admin :title="$c('list_title')">
    <h1 class="text-xl font-semibold">{{ $c('list_title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ $c('list_intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.service_compensations.index', 'statuses' => $c('states') + ['all' => $c('all')], 'status' => $state, 'counts' => $counts, 'keep' => []])
    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ $c('list_empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ $c('decided_at') }}</th><th>{{ __('complaint.number') }}</th><th>{{ $c('on') }}</th><th>{{ __('complaint_service.seller') }}</th><th class="text-right">{{ $c('amount') }}</th><th>{{ $c('state') }}</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="whitespace-nowrap">{{ W::time($row->decided_at) }}</td>
                            <td class="whitespace-nowrap font-mono"><a href="{{ route('admin.complaints.show', $row->complaint->number) }}#comp" class="text-indigo-700 hover:underline">{{ $row->complaint->number }}</a></td>
                            <td>{{ $row->booking->words() }}<span class="block font-mono text-xs text-gray-500">{{ $row->booking->number }}</span></td>
                            <td>{{ $row->booking->provider_name }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($row->amount_paisa) }}</td>
                            <td>{{ $c('states.'.$row->state) }}@if ($row->paid_at)<span class="block text-xs text-gray-500">{{ $c('from_short.'.$row->paid_from) }}, {{ $row->reference }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
