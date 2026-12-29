{{-- M69.01 A month with the price of each night by kind of room, and the special prices that still count (/panel/hotel_rates?month=…). Needs $types, $days, $first, $rates. Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Operations\Support\ScheduleRules; use App\Support\Access\Access; use App\Support\Display; $boss = Access::allows('service.hotel.room.manage'); $today = now('Asia/Dhaka')->toDateString(); @endphp
<x-layouts.panel :title="__('hotel_rates.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('hotel_rates.title') }}</h1>@if ($boss && $types->isNotEmpty())<a href="{{ route('panel.hotel_rates.create') }}" class="btn-primary">+ {{ __('hotel_rates.new') }}</a>@endif</div>
    @include('hotel_rooms::partials.nav', ['at' => 'prices'])
    @if ($types->isEmpty())<p class="card max-w-2xl">{{ __('hotel_rooms.no_types') }}</p>
    @else
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('hotel_rates.special') }}</h2><p class="help">{{ __('hotel_rates.which') }}</p>
            @if ($rates->isEmpty())<p class="mt-2 text-gray-600">{{ __('hotel_rates.none') }}</p>
            @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($rates as $rate)<li class="flex items-center justify-between gap-3 py-2"><span><span class="font-medium">{{ $rate->name }}</span> · {{ $rate->type?->name }}
                <span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$rate->from_on ? __('hotel_rates.days', ['from' => Display::date($rate->from_on), 'to' => Display::date($rate->to_on)]) : null, $rate->weekdays ? implode(', ', array_map(fn ($d) => __('hotel_rates.weekdays.'.$d), $rate->weekdays)) : null])) }}</span></span>
                <span class="flex shrink-0 items-center gap-3"><span class="font-medium">{{ Money::show($rate->price_paisa) }}</span>@if ($boss)<a href="{{ route('panel.hotel_rates.edit', $rate) }}" class="btn-link">{{ __('ui.edit') }}</a>@endif</span></li>@endforeach</ul>@endif</section>
        <div class="mb-2 flex items-center gap-2"><a href="{{ route('panel.hotel_rates.index', ['month' => $first->subMonth()->format('Y-m')]) }}" class="btn-secondary" aria-label="{{ __('hotel_rates.prev') }}">←</a><h2 class="min-w-24 text-center text-lg font-semibold">{{ Display::digits($first->format('m-Y')) }}</h2><a href="{{ route('panel.hotel_rates.index', ['month' => $first->addMonth()->format('Y-m')]) }}" class="btn-secondary" aria-label="{{ __('hotel_rates.next') }}">→</a></div>
        <div class="card max-w-3xl overflow-x-auto !p-0"><table class="table"><thead><tr><th>{{ __('hotel_rates.night') }}</th>@foreach ($types as $type)<th class="text-right">{{ $type->name }}</th>@endforeach</tr></thead><tbody>
            @foreach ($days as $d)<tr @class(['bg-emerald-50' => $d['day']->toDateString() === $today])><td class="whitespace-nowrap">{{ Display::number($d['day']->day) }} <span class="text-sm text-gray-600">{{ __('hotel_rates.weekdays.'.ScheduleRules::weekdayKey($d['day'])) }}</span></td>
                @foreach ($d['prices'] as [$type, $rate])@php $price = $rate?->price_paisa ?? $type->price_paisa; @endphp<td class="text-right">{{ $price === null ? __('hotel_rates.empty') : Money::show($price) }}@if ($rate)<span class="block text-xs text-amber-800">{{ $rate->name }}</span>@endif</td>@endforeach</tr>@endforeach
        </tbody></table></div>
    @endif
</x-layouts.panel>
