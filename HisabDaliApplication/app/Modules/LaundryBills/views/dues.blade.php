{{-- M43.05 Customers of the laundry who owe, with ages (/panel/laundry_bills/dues), read from the book of dues. Needs $rows (DuesBook), $total, $buckets, $ages. Added by hand (batch 27). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $names = collect(['0_30' => $ages[0], '31_90' => $ages[0], '91_plus' => $ages[1]])->map(fn ($n, $key) => __('laundry_bills.dues.buckets.'.$key, ['n' => Display::number($n)]));
@endphp
<x-layouts.panel :title="__('laundry_bills.nav.dues')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_bills.nav.dues') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_bills.dues.intro') }} <a href="{{ route('panel.dues.index') }}" class="underline">{{ __('laundry_bills.dues.all') }}</a></p>
    @include('laundry_bills::partials.nav', ['at' => 'dues'])
    @if ($rows === [])<p class="card text-gray-600">{{ __('laundry_bills.dues.none') }}</p>
    @else
        <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
            <div class="card !p-3"><dt class="text-gray-600">{{ __('laundry_bills.dues.total') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($total) }}</dd></div>
            @foreach ($names as $key => $name)<div class="card !p-3"><dt class="text-gray-600">{{ $name }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($buckets[$key]) }}</dd></div>@endforeach
        </dl>
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($rows as $row)
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <span class="min-w-0"><a href="{{ route('panel.dues.show', $row['party_id']) }}" class="font-medium underline decoration-gray-300">{{ $row['party_name'] }}</a>
                        <span class="block text-sm text-gray-600">@foreach ($names as $key => $name)@if ($row['buckets'][$key] > 0)<span class="mr-2">{{ $name }}: {{ Money::show($row['buckets'][$key]) }}</span>@endif @endforeach</span></span>
                    <span class="flex items-center gap-3"><span class="font-semibold tabular-nums">{{ Money::show($row['amount']) }}</span>@allowed('core.sales.collection.create')<a href="{{ route('panel.collections.create', ['party' => $row['party_id']]) }}" class="btn-secondary">{{ __('laundry_bills.dues.collect') }}</a>@endallowed</span>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
