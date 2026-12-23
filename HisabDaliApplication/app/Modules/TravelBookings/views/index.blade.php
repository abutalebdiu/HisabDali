{{-- M44.03 Bookings of a travel agency (/panel/travel_bookings). Needs what BookingController::index gives. Added by hand (batch 27). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('service.travel.booking.manage'); $all = array_sum($counts); @endphp
<x-layouts.panel :title="__('travel_bookings.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('travel_bookings.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('travel_bookings.intro') }}</p></div>
        @if ($may && $open > 0)<a href="{{ route('panel.travel_bookings.create', $group ? ['group' => $group->getKey()] : []) }}" class="btn-primary">+ {{ __('travel_bookings.new') }}</a>@endif
    </div>
    @include('travel_bookings::partials.nav', ['at' => 'list'])
    @error('booking')<p class="alert-error" role="alert">{{ $message }}</p>@enderror

    @if ($may && $open === 0)
        <p class="card mb-4 text-sm">{{ __('travel_bookings.no_group') }} @if (Access::allows('service.travel.package.view') && Route::has('panel.travel_packages.index'))<a href="{{ route('panel.travel_packages.index') }}" class="btn-link">{{ __('travel_bookings.to_packages') }}</a>@endif</p>
    @endif

    @if ($group)
        <section class="card mb-4" aria-labelledby="group-title">
            <h2 id="group-title" class="font-semibold">{{ $group->label() }}</h2>
            <p class="text-sm text-gray-600">{{ $group->stateLabel() }} · {{ __('travel_bookings.seats', ['seats' => Display::number($seats['seats']), 'taken' => Display::number($seats['taken']), 'left' => Display::number($seats['left'])]) }}@if ($seats['waiting'] > 0) · {{ __('travel_bookings.waiting_n', ['n' => Display::number($seats['waiting'])]) }}@endif</p>
            @if ($next)<p class="mt-2 text-sm">{{ __('travel_bookings.next_in_line') }} <a href="{{ route('panel.travel_bookings.show', $next) }}" class="btn-link">{{ $next->party?->name }}</a></p>@endif
            @if ($notIncome > 0)
                <p class="mt-2 text-sm text-amber-800">{{ __('travel_bookings.not_income', ['n' => Display::number($notIncome)]) }}</p>
                @allowed('service.travel.money.manage')<form method="POST" action="{{ route('panel.travel_bookings.income', $group) }}" class="mt-2">@csrf<button type="submit" class="btn-primary">{{ __('travel_bookings.buttons.income') }}</button></form>@endallowed
            @endif
        </section>
    @endif

    @if ($all > 0 || $group)
        <form method="GET" action="{{ route('panel.travel_bookings.index') }}" class="mb-3 flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $search }}" class="input sm:max-w-xs" placeholder="{{ __('travel_bookings.search') }}" aria-label="{{ __('ui.search') }}">
            <select name="group" class="input !w-auto max-w-full" aria-label="{{ __('travel_bookings.fields.group_id') }}"><option value="">{{ __('travel_bookings.every_group') }}</option>@foreach ($groups as $id => $name)<option value="{{ $id }}" @selected((string) $group?->getKey() === (string) $id)>{{ $name }}</option>@endforeach</select>
            <select name="state" class="input !w-auto" aria-label="{{ __('travel_bookings.columns.state') }}"><option value="">{{ __('travel_bookings.every_state') }} ({{ Display::number($all) }})</option>@foreach ($counts as $key => $count)<option value="{{ $key }}" @selected($state === $key)>{{ __('travel_bookings.states.'.$key) }} ({{ Display::number($count) }})</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        @if ($bookings->isEmpty())
            <p class="card text-gray-600">{{ __('ui.no_match') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($bookings as $booking)@include('travel_bookings::partials.item', ['booking' => $booking, 'money' => $money[(string) $booking->getKey()]])@endforeach</ul>
            <div class="mt-4">{{ $bookings->links() }}</div>
        @endif
    @else
        <p class="card text-gray-600">{{ __('travel_bookings.none') }}</p>
    @endif
</x-layouts.panel>
