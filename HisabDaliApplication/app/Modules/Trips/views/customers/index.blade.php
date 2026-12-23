{{-- M39.04 Customers with trips that are not paid (/panel/trips/customers). Needs $rows (TripDues::customers), $owed, $ahead. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<x-layouts.panel :title="__('trips.nav.customers')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('trips.nav.customers') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('trips.customers.intro') }}</p>
    @include('trips::partials.nav', ['at' => 'customers'])
    @if ($rows === [])<p class="card text-gray-600">{{ __('trips.customers.none') }}</p>
    @else
        <dl class="mb-4 grid grid-cols-2 gap-2 text-sm sm:max-w-md">
            <div class="card !p-3"><dt class="text-gray-600">{{ __('trips.cols.owed') }}</dt><dd class="text-lg font-semibold text-rose-700">{{ Money::show($owed) }}</dd></div>
            <div class="card !p-3"><dt class="text-gray-600">{{ __('trips.customers.ahead') }}</dt><dd class="text-lg font-semibold">{{ Money::show($ahead) }}</dd></div>
        </dl>
        <ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($rows as $r)
                <li class="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
                    <div class="min-w-0"><a href="{{ route('panel.trips.customer', $r['party']) }}" class="font-medium text-emerald-800 hover:underline">{{ $r['party']->name }}</a>
                        @if ($r['owed'] > 0)<p class="text-xs text-gray-600">{{ __('trips.customers.trips', ['count' => Display::number($r['trips'])]) }} · {{ __('trips.customers.oldest', ['day' => Display::date(Carbon::parse($r['oldest'])), 'days' => Display::number($r['days'])]) }}</p>@endif</div>
                    <div class="text-right text-sm">@if ($r['owed'] > 0)<p class="font-semibold text-rose-700">{{ Money::show($r['owed']) }}</p>@endif @if ($r['ahead'] > 0)<p class="text-sky-700">{{ __('trips.ahead', ['amount' => Money::show($r['ahead'])]) }}</p>@endif</div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
