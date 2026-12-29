{{-- M68.01 The list of bookings (/panel/event_bookings/list?tab=…&q=…). First made by hisab:crud, then changed by hand (batch 40). Needs $bookings, $money (null = this person sees no sums), $words, $tab, $tabs. --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $today = now('Asia/Dhaka')->toDateString(); @endphp
<x-layouts.panel :title="__('event_bookings.nav.list')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('event_bookings.nav.list') }}</h1>@if (Access::allows('service.events.booking.manage'))<a href="{{ route('panel.event_bookings.create') }}" class="btn-primary">{{ __('event_bookings.new') }}</a>@endif</div>
    @include('event_bookings::partials.nav', ['at' => 'list'])
    <form method="GET" action="{{ route('panel.event_bookings.list') }}" class="mb-3 flex max-w-xl gap-2" role="search"><input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('event_bookings.list.search') }}" aria-label="{{ __('event_bookings.list.search') }}"><button type="submit" class="btn-secondary shrink-0">{{ __('ui.search') }}</button></form>
    @if ($words === '')<div class="mb-3 flex flex-wrap gap-2 text-sm">@foreach ($tabs as $key)<a href="{{ route('panel.event_bookings.list', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $tab === $key, 'bg-gray-100 text-gray-700' => $tab !== $key])>{{ __('event_bookings.list.tabs.'.$key) }}</a>@endforeach</div>@endif
    <section class="card max-w-3xl !p-0">
        @if ($bookings->isEmpty())<p class="p-4 text-gray-600">{{ __('event_bookings.list.none') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($bookings as $booking)
            <li><a href="{{ route('panel.event_bookings.show', $booking) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                <span class="min-w-0"><span class="block font-medium">{{ $booking->title }}</span>
                    <span class="block text-sm text-gray-700">{{ $booking->event_on->toDateString() === $today ? __('event_bookings.list.today') : Display::date($booking->event_on) }} · {{ $booking->whereLabel() }}@if ($booking->guests) · {{ __('event_bookings.n_guests', ['n' => Display::number($booking->guests)]) }}@endif</span>
                    <span class="block text-xs text-gray-500">{{ $booking->customer() }} · {{ Display::digits($booking->code()) }}</span></span>
                <span class="flex shrink-0 flex-col items-end gap-1 text-right text-sm">@include('event_bookings::partials.state')
                    @if ($booking->state === 'held' && ! $booking->holdIsOver() && $booking->held_until)<span class="text-xs text-gray-600">{{ __('event_bookings.list.until', ['day' => Display::date($booking->held_until)]) }}</span>@endif
                    @if ($money && ($m = $money[$booking->id] ?? null) && $m['due'] > 0 && $booking->state !== 'held')<span class="font-medium">{{ __('event_bookings.list.left', ['sum' => Money::show($m['due'])]) }}</span>@endif</span></a></li>
        @endforeach</ul>@endif
    </section>
    <div class="mt-3 max-w-3xl">{{ $bookings->links() }}</div>
</x-layouts.panel>
