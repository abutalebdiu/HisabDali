{{--
    M68.01 The calendar (/panel/event_bookings?month=…&hall=…&day=…&guests=…):
    first the question of the telephone, "is this day free?", then the month: a
    grid on a wide page, a list of days on a phone. No sum here. Needs
    $calendar, $month, $hall, $halls, $shifts, $day, $guests, $answer. Added by
    hand (batch 40).
--}}
@php
    use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $may = Access::allows('service.events.booking.manage'); $first = $calendar['first'];
    $at = fn (CarbonImmutable $m) => route('panel.event_bookings.index', array_filter(['month' => $m->format('Y-m'), 'hall' => $hall?->id]));
    $named = Display::digits($first->format('m-Y')); $weekdays = __('event_bookings.weekdays');
    $page = route('panel.event_bookings.index', absolute: false); $words = \Illuminate\Support\Arr::only((array) __('event_bookings.calendar'), ['held', 'booked', 'free', 'outside']);
@endphp
<x-layouts.panel :title="__('event_bookings.calendar.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('event_bookings.title') }}</h1>@if ($may)<a href="{{ route('panel.event_bookings.create') }}" class="btn-primary">{{ __('event_bookings.new') }}</a>@endif</div>
    @include('event_bookings::partials.nav', ['at' => 'calendar'])
    @if ($halls->isEmpty())<p class="card mb-4 max-w-3xl">{{ __('event_bookings.calendar.no_halls') }} @if (Route::has('panel.event_halls.index') && Access::allows('service.events.package.view'))<a href="{{ route('panel.event_halls.index') }}" class="btn-link">{{ __('event_bookings.calendar.halls_link') }}</a>@endif</p>
    @elseif ($shifts->isEmpty())<p class="card mb-4 max-w-3xl">{{ __('event_bookings.calendar.no_shifts') }} @if (Route::has('panel.event_halls.index') && Access::allows('service.events.package.view'))<a href="{{ route('panel.event_halls.index') }}" class="btn-link">{{ __('event_bookings.calendar.halls_link') }}</a>@endif</p>@endif

    <section class="card mb-4 max-w-3xl">
        <h2 class="font-semibold">{{ __('event_bookings.calendar.ask') }}</h2>
        <form method="GET" action="{{ route('panel.event_bookings.index') }}" class="mt-2 grid grid-cols-2 items-end gap-3 sm:grid-cols-3">
            <div><label for="ask_day" class="label">{{ __('event_bookings.fields.day') }}</label><input type="date" id="ask_day" name="day" value="{{ $day }}" class="input" required></div>
            <div><label for="ask_guests" class="label">{{ __('event_bookings.fields.guests') }}</label><input type="text" inputmode="numeric" id="ask_guests" name="guests" value="{{ $guests ? Display::digits((string) $guests) : '' }}" maxlength="7" class="input" autocomplete="off"></div>
            <button type="submit" class="btn-primary col-span-2 sm:col-span-1">{{ __('event_bookings.calendar.ask_button') }}</button>
        </form>
        @if ($answer)
            <div class="mt-4" role="status"><p class="font-semibold">{{ __('event_bookings.calendar.answer', ['day' => Display::date(CarbonImmutable::parse($answer['day']))]) }}</p>
                @if ($answer['shut'] !== null)<p class="mt-1 text-rose-700">{{ __('event_bookings.calendar.shut', ['words' => $answer['shut']]) }}</p>
                @else
                    @if ($answer['halls'] !== [] && $answer['free'] === 0)<p class="mt-1 text-rose-700">{{ __('event_bookings.calendar.nothing_free') }}</p>@endif
                    @foreach ($answer['halls'] as $one)
                        <div class="mt-2"><p class="font-medium">{{ $one['hall']->name }} @if ($one['hall']->guests_fit !== null)<span @class(['text-sm font-normal', 'text-gray-600' => $one['fits'], 'text-amber-800' => ! $one['fits']])>{{ __('event_bookings.calendar.'.($one['fits'] ? 'fits' : 'fits_not'), ['n' => Display::number($one['hall']->guests_fit)]) }}</span>@endif</p>
                            <div class="mt-1 grid grid-cols-2 gap-2 sm:grid-cols-4">@foreach ($one['slots'] as $slot)@include('event_bookings::partials.slot', ['hall' => $one['hall'], 'day' => $answer['day'], 'past' => $answer['day'] < now('Asia/Dhaka')->toDateString()])@endforeach</div></div>
                    @endforeach
                    <p class="mt-2 text-sm text-gray-700">{{ $answer['outside'] > 0 ? __('event_bookings.calendar.outside_n', ['n' => Display::number($answer['outside'])]) : __('event_bookings.calendar.outside_none') }} @if ($answer['most'] !== null){{ __('event_bookings.calendar.outside_most', ['n' => Display::number($answer['most'])]) }}@endif
                        @if ($may)<a href="{{ route('panel.event_bookings.create', array_filter(['day' => $answer['day'], 'hall' => 'outside', 'guests' => $guests ?: null])) }}" class="btn-link">{{ __('event_bookings.outside') }}: {{ __('event_bookings.calendar.take') }}</a>@endif</p>
                @endif</div>
        @endif
    </section>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2"><a href="{{ $at($first->subMonth()) }}" class="btn-secondary" aria-label="{{ __('event_bookings.calendar.prev') }}">←</a><h2 class="min-w-24 text-center text-lg font-semibold">{{ $named }}</h2><a href="{{ $at($first->addMonth()) }}" class="btn-secondary" aria-label="{{ __('event_bookings.calendar.next') }}">→</a></div>
        @if ($halls->count() > 1)<form method="GET" action="{{ route('panel.event_bookings.index') }}" class="flex items-center gap-2"><input type="hidden" name="month" value="{{ $month }}"><select name="hall" class="input" aria-label="{{ __('event_bookings.fields.hall_id') }}"><option value="">{{ __('event_bookings.calendar.all_halls') }}</option>@foreach ($halls as $h)<option value="{{ $h->id }}" @selected($hall?->id === $h->id)>{{ $h->name }}</option>@endforeach</select><button type="submit" class="btn-secondary shrink-0">{{ __('event_bookings.calendar.show') }}</button></form>@endif
    </div>
    @if ($may && $halls->isNotEmpty() && $shifts->isNotEmpty())<p class="help mb-2">{{ __('event_bookings.calendar.press') }}</p>@endif
    <div class="mb-1 hidden grid-cols-7 gap-1 text-center text-sm font-medium text-gray-600 sm:grid" aria-hidden="true">@foreach ($weekdays as $w)<span>{{ $w }}</span>@endforeach</div>
    {{-- Up to two hundred places on a page: one line for a day, the look of a place said once here (a free one plain, .h held, .b booked, .o outside, span = not to press), short links (at = day, hall and shift, read by create()). --}}
    <ol class="grid gap-2 sm:grid-cols-7 sm:gap-1 [&>li]:rounded-lg [&>li]:border [&>li]:p-2 [&_b]:font-semibold [&_i]:text-sm [&_i]:not-italic [&_i]:text-gray-600 sm:[&_i]:hidden [&_p]:mt-1 [&_p]:text-xs [&_p]:text-gray-600 [&_div]:mt-0.5 [&_div]:grid [&_div]:grid-cols-3 [&_div]:gap-1 sm:[&_div]:grid-cols-1 [&_:is(a,span)]:block [&_:is(a,span)]:rounded-lg [&_:is(a,span)]:border [&_:is(a,span)]:border-gray-200 [&_:is(a,span)]:px-2 [&_:is(a,span)]:py-1.5 [&_:is(a,span)]:text-sm sm:[&_:is(a,span)]:px-1.5 sm:[&_:is(a,span)]:py-1 sm:[&_:is(a,span)]:text-xs [&_a]:bg-white [&_a]:text-gray-700 [&_a]:hover:border-emerald-600 [&_span]:text-gray-500 [&_a.h]:border-amber-300 [&_a.h]:bg-amber-50 [&_a.h]:text-amber-900 [&_a.b]:border-emerald-600 [&_a.b]:bg-emerald-700 [&_a.b]:text-white [&>li>a]:mt-1 [&_a.o]:border-sky-300 [&_a.o]:bg-sky-50 [&_a.o]:text-sky-900">
        @for ($i = 0; $i < $first->dayOfWeek; $i++)<li class="hidden !border-0 sm:block" aria-hidden="true"></li>@endfor
        @foreach ($calendar['days'] as $d)<li @class(['border-emerald-600' => $d['today'], 'border-gray-200' => ! $d['today'], 'bg-gray-50 text-gray-500' => $d['past'], 'bg-white' => ! $d['past'], 'hidden sm:block' => $d['past'] && ! collect($d['halls'])->flatMap(fn ($h) => $h['slots'])->contains(fn ($s) => $s['booking'] !== null) && $d['outside'] === []])><b>{{ Display::number($d['day']->day) }}</b> <i>{{ $weekdays[$d['day']->dayOfWeek] }}</i>@if ($d['shut'] !== null)<p class="!text-rose-700">{{ __('event_bookings.calendar.shut', ['words' => $d['shut']]) }}</p>@endif
@foreach ($d['halls'] as $one)@if ($halls->count() > 1 && ! $hall)<p>{{ $one['hall']->name }}</p>@endif<div>@foreach ($one['slots'] as $slot)@if ($slot['booking'])<a href="{{ $page }}/{{ $slot['booking']->id }}" title="{{ $slot['booking']->title }}" class="{{ $slot['booking']->state === 'held' ? 'h' : 'b' }}">{{ $slot['shift']->name }} · {{ $words[$slot['booking']->state === 'held' ? 'held' : 'booked'] }}</a>@elseif ($may && ! $d['past'] && $d['shut'] === null)<a href="{{ $page }}/create?at={{ \App\Modules\EventBookings\Support\Calendar::at($d['day'], $one['hall'], $slot['shift']) }}">{{ $slot['shift']->name }} · {{ $words['free'] }}</a>@else<span>{{ $slot['shift']->name }}@unless ($d['past'] || $d['shut'] !== null) · {{ $words['free'] }}@endunless</span>@endif @endforeach</div>@endforeach
@foreach ($d['outside'] as $b)<a href="{{ $page }}/{{ $b->id }}" class="{{ $b->state === 'held' ? 'h' : 'o' }}">{{ $words['outside'] }}: {{ $b->title }}</a>@endforeach</li>@endforeach
    </ol>
</x-layouts.panel>
