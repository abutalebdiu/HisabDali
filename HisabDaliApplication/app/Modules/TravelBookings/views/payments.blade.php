{{-- M44.03 All instalments of the agency (/panel/travel_payments): late, due today, soon, later. Needs what BookingReportController::payments gives. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\TravelBookings\Support\BookingWords; use App\Support\Display; $gid = $group?->getKey(); @endphp
<x-layouts.panel :title="__('travel_bookings.payments_title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('travel_bookings.payments_title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('travel_bookings.payments_intro') }}</p>
    @include('travel_bookings::partials.nav', ['at' => 'payments'])
    <div class="mb-4 grid grid-cols-2 gap-2 lg:grid-cols-4">
        @foreach ($sums as $key => $sum)
            <a href="{{ route('panel.travel_payments.index', array_filter(['state' => $state === $key ? null : $key, 'group' => $gid])) }}" @class(['card !p-3', '!border-emerald-600' => $state === $key]) @if ($state === $key) aria-current="true" @endif>
                <span @class(['block text-sm', 'text-rose-700' => $key === 'late' && $sum['n'] > 0, 'text-gray-600' => $key !== 'late' || $sum['n'] === 0])>{{ __('travel_bookings.due_states.'.$key) }} ({{ Display::number($sum['n']) }})</span><span class="block font-semibold">{{ Money::show($sum['paisa']) }}</span></a>
        @endforeach
    </div>
    @if ($groups !== [])
        <form method="GET" action="{{ route('panel.travel_payments.index') }}" class="mb-3 flex flex-wrap gap-2">@if ($state)<input type="hidden" name="state" value="{{ $state }}">@endif
            <select name="group" class="input !w-auto max-w-full" aria-label="{{ __('travel_bookings.fields.group_id') }}"><option value="">{{ __('travel_bookings.every_group') }}</option>@foreach ($groups as $id => $name)<option value="{{ $id }}" @selected((string) $gid === (string) $id)>{{ $name }}</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('travel_bookings.buttons.show_group') }}</button></form>
    @endif
    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ __('travel_bookings.no_dues') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($rows as $row)
                @php $booking = $row['booking']; @endphp
                <li class="flex items-start justify-between gap-3 px-3 py-3 sm:px-4">
                    <div class="min-w-0"><a href="{{ route('panel.travel_bookings.show', $booking) }}" class="block font-medium hover:underline">{{ $booking->party?->name }}</a>
                        <p class="text-sm text-gray-700">{{ $booking->group?->label() }}</p>
                        <p class="text-xs text-gray-600">{{ Display::digits($booking->number()) }} · {{ __('travel_bookings.nth', ['no' => Display::number($row['no']), 'of' => Display::number($row['of'])]) }}</p></div>
                    <div class="shrink-0 text-right text-sm"><p class="font-semibold">{{ Money::show($row['left']) }}</p>
                        <p @class(['text-xs', 'text-rose-700' => $row['state'] === 'late', 'text-gray-600' => $row['state'] !== 'late'])>{{ BookingWords::day($row['due_on']) }}</p>
                        <div class="mt-1 flex justify-end gap-2">@if ($call && $booking->party?->mobile)<a href="tel:{{ $booking->party->mobile }}" class="btn-secondary !px-3 !py-1">{{ __('travel_bookings.buttons.call') }}</a>@endif
                            @if ($take)<a href="{{ route('panel.travel_bookings.show', $booking) }}#receive" class="btn-secondary !px-3 !py-1">{{ __('travel_bookings.buttons.take') }}</a>@endif</div></div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
    <p class="mt-4 text-xs text-gray-500">{{ __('travel_bookings.no_sms') }}</p>
</x-layouts.panel>
