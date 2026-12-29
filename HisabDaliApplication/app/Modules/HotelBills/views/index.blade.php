{{-- M69.04 Who owes what (/panel/hotel_bills?tab=…). A press opens the booking, where the money is taken. Needs $board, $tab, $tabs, $most. Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $sees = Access::allows('service.hotel.booking.view'); @endphp
<x-layouts.panel :title="__('hotel_bills.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('hotel_bills.title') }}</h1>
    <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-2">@if (Access::allows('service.hotel.bill.record'))<a href="{{ route('panel.hotel_bills.room') }}" class="btn-primary">{{ __('hotel_bills.room.title') }}</a>@endif
        @if (Access::allows('service.hotel.bill.manage'))<a href="{{ route('panel.hotel_bills.rules') }}" class="btn-link !px-0">{{ __('hotel_bills.rules.title') }}</a>@endif<a href="{{ route('panel.hotel_bills.report') }}" class="btn-link !px-0">{{ __('hotel_bills.report.title') }}</a></div>
    <div class="mb-2 flex flex-wrap gap-2 text-sm">@foreach ($tabs as $key)<a href="{{ route('panel.hotel_bills.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $tab === $key, 'bg-gray-100 text-gray-700' => $tab !== $key])>{{ __('hotel_bills.tabs.'.$key) }}</a>@endforeach</div>
    <p class="help mb-3">{{ __('hotel_bills.tab_help.'.$tab) }}</p>
    <section class="card max-w-3xl !p-0">
        @if ($board['rows']->isEmpty())<p class="p-4 text-gray-600">{{ __('hotel_bills.none') }}</p>
        @else<p class="border-b border-gray-100 px-4 py-3 font-semibold">{{ __('hotel_bills.sum', ['sum' => Money::show($board['sum'])]) }}</p>
            <ul class="divide-y divide-gray-100">@foreach ($board['rows']->take($most) as $one)@php $stay = $one['stay']; @endphp
                <li><a href="{{ $sees ? route('panel.hotel_stays.show', $stay) : route('panel.hotel_bills.paper', $stay) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ __('hotel_bills.room_n', ['n' => $stay->roomsLabel()]) }} · {{ $stay->guest() }}</span><span class="block text-sm text-gray-700">{{ $stay->daysLabel() }}</span>
                    @if ($one['money']['charges'] > 0)<span class="block text-xs text-gray-600">{{ __('hotel_bills.show.charges') }}: {{ Money::show($one['money']['charges']) }}</span>@endif</span><span class="shrink-0 font-semibold">{{ Money::show($one['sum']) }}</span></a></li>@endforeach</ul>
            @if ($board['rows']->count() > $most)<p class="help px-4 py-2">{{ __('hotel_bills.more', ['n' => Display::number($board['rows']->count() - $most)]) }}</p>@endif
        @endif
    </section>
</x-layouts.panel>
