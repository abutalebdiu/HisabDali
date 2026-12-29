{{--
    M69.02 The calendar of rooms (/panel/hotel_stays?from=…&nights=…&people=…):
    first the question of the telephone, "is there a room from the 24th for two
    nights?", then fourteen days: rooms by days on a wide page, a list by day on
    a phone. No sum of a booking here. Needs $calendar, $from, $asked, $counts,
    $answer, $prices. Added by hand (batch 41).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Operations\Support\ScheduleRules; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $may = Access::allows('service.hotel.booking.manage'); $today = now('Asia/Dhaka')->toDateString(); $days = $calendar['days']; $first = CarbonImmutable::parse($from);
    $wd = fn (string $d) => __('hotel_rates.weekdays.'.ScheduleRules::weekdayKey(CarbonImmutable::parse($d))); $page = route('panel.hotel_stays.index', absolute: false);
    $look = ['booked' => 'bg-sky-100 text-sky-900 border-sky-300', 'in' => 'bg-emerald-700 text-white border-emerald-700', 'out' => 'bg-gray-100 text-gray-600 border-gray-200', 'shut' => 'bg-rose-50 text-rose-800 border-rose-200', 'free' => 'bg-white text-gray-600 border-gray-200'];
    $words = (array) __('hotel_stays.cells'); $move = fn (int $n) => route('panel.hotel_stays.index', ['from' => $first->addDays($n)->toDateString()]);
@endphp
<x-layouts.panel :title="__('hotel_stays.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('hotel_stays.title') }}</h1>@if ($may && $calendar['rooms']->isNotEmpty())<a href="{{ route('panel.hotel_stays.create') }}" class="btn-primary">+ {{ __('hotel_stays.new') }}</a>@endif</div>
    @include('hotel_stays::partials.nav', ['at' => 'calendar'])
    @if ($calendar['rooms']->isEmpty())<p class="card max-w-2xl">{{ __('hotel_rooms.none') }} @if (Access::allows('service.hotel.room.view'))<a href="{{ route('panel.hotel_rooms.index') }}" class="btn-link">{{ __('hotel_rooms.title') }}</a>@endif</p>
    @else
    <p class="mb-3 text-sm text-gray-700">{{ __('hotel_stays.today', ['come' => Display::number($counts['come']), 'leave' => Display::number($counts['leave']), 'in' => Display::number($counts['in'])]) }}@if ($counts['late'] > 0) <a href="{{ route('panel.hotel_stays.list', ['tab' => 'late']) }}" class="text-amber-800 underline">{{ __('hotel_stays.today_late', ['n' => Display::number($counts['late'])]) }}</a>@endif</p>
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('hotel_stays.free.ask') }}</h2>
        <form method="GET" action="{{ route('panel.hotel_stays.index') }}" class="mt-2 grid grid-cols-2 items-end gap-3 sm:grid-cols-4">
            <div class="col-span-2 sm:col-span-1"><label for="ask_from" class="label">{{ __('hotel_stays.fields.arrive_on') }}</label><input type="date" id="ask_from" name="from" value="{{ $asked['from'] }}" class="input" required></div>
            <div><label for="ask_nights" class="label">{{ __('hotel_stays.fields.nights') }}</label><input type="text" inputmode="numeric" id="ask_nights" name="nights" value="{{ Display::digits((string) ($asked['nights'] ?? 1)) }}" maxlength="3" class="input" autocomplete="off"></div>
            <div><label for="ask_people" class="label">{{ __('hotel_stays.fields.people') }}</label><input type="text" inputmode="numeric" id="ask_people" name="people" value="{{ $asked['people'] ? Display::digits((string) $asked['people']) : '' }}" maxlength="4" class="input" autocomplete="off"></div>
            <button type="submit" class="btn-primary col-span-2 sm:col-span-1">{{ __('hotel_stays.free.button') }}</button></form>
        @if ($answer !== null)<div class="mt-4" role="status"><p class="font-semibold">{{ __('hotel_stays.free.answer', ['from' => Display::date(CarbonImmutable::parse($asked['from'])), 'to' => Display::date(CarbonImmutable::parse($asked['leave'])), 'n' => Display::number($asked['nights'])]) }}</p>
            @if ($answer->isEmpty())<p class="mt-1 text-rose-700">{{ __('hotel_stays.free.none') }}</p>
            @else<ul class="mt-1 divide-y divide-gray-100">@foreach ($answer as $row)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><span class="font-medium">{{ $row['type']->name }}</span> · {{ __('hotel_stays.free.rooms', ['n' => Display::number($row['rooms']->count())]) }}
                @if ($row['type']->guests_fit !== null)<span @class(['block text-sm', 'text-gray-600' => $row['fits'], 'text-amber-800' => ! $row['fits']])>{{ __('hotel_stays.free.'.($row['fits'] ? 'fits' : 'fits_not'), ['n' => Display::number($row['type']->guests_fit)]) }}</span>@endif
                @if ($prices)<span class="block text-sm text-gray-700">{{ $row['total'] === null ? __('hotel_room_types.no_price') : __('hotel_stays.free.price', ['sum' => Money::show($row['total']), 'n' => Display::number($asked['nights'])]) }}</span>@endif</span>
                @if ($may)<a href="{{ route('panel.hotel_stays.create', array_filter(['from' => $asked['from'], 'nights' => $asked['nights'], 'people' => $asked['people'], 'room' => $row['rooms']->first()->id])) }}" class="btn-secondary">{{ __('hotel_stays.free.take') }}</a>@endif</li>@endforeach</ul>@endif</div>@endif
    </section>

    <div class="mb-2 flex flex-wrap items-center gap-2"><a href="{{ $move(-count($days)) }}" class="btn-secondary" aria-label="{{ __('hotel_stays.calendar.prev') }}">←</a><h2 class="text-center font-semibold">{{ __('hotel_stays.calendar.span', ['from' => Display::date($first), 'to' => Display::date(CarbonImmutable::parse($days[count($days) - 1]))]) }}</h2><a href="{{ $move(count($days)) }}" class="btn-secondary" aria-label="{{ __('hotel_stays.calendar.next') }}">→</a>@if ($from !== $today)<a href="{{ route('panel.hotel_stays.index') }}" class="btn-link">{{ __('hotel_stays.calendar.today') }}</a>@endif</div>
    <p class="mb-2 flex flex-wrap gap-2 text-xs">@foreach (['free', 'booked', 'in', 'shut'] as $s)<span class="rounded border px-2 py-0.5 {{ $look[$s] }}">{{ $words[$s] }}</span>@endforeach @if ($may)<span class="text-gray-600">{{ __('hotel_stays.calendar.press') }}</span>@endif</p>

    {{-- Wide page: one line for a room; days of the same booking are one cell. --}}
    <div class="hidden overflow-x-auto md:block"><table class="w-full border-separate border-spacing-0.5 text-xs"><thead><tr><th class="px-1 text-left">{{ __('hotel_rooms.singular') }}</th>@foreach ($days as $d)<th @class(['min-w-12 px-1 text-center font-medium', 'text-emerald-800' => $d === $today, 'text-gray-600' => $d !== $today])>{{ Display::number((int) substr($d, 8)) }}<span class="block font-normal">{{ $wd($d) }}</span></th>@endforeach</tr></thead><tbody>
        @foreach ($calendar['rooms'] as $room)<tr><th class="whitespace-nowrap px-1 text-left font-semibold">{{ $room->label() }} <span class="font-normal text-gray-600">{{ $room->type?->name }}</span></th>
            @for ($i = 0; $i < count($days);)@php
                $cell = $calendar['cells'][$room->id][$days[$i]]; $n = 1; $same = fn (array $next) => $cell['stay'] !== null ? $next['stay']?->id === $cell['stay']->id : $cell['shut'] !== null && $next['shut']?->id === $cell['shut']->id;
                while ($i + $n < count($days) && $same($calendar['cells'][$room->id][$days[$i + $n]])) { $n++; }
            @endphp<td colspan="{{ $n }}">@if ($cell['stay'])<a href="{{ $page }}/{{ $cell['stay']->id }}" title="{{ $cell['stay']->guest() }}, {{ $words[$cell['state']] }}" class="block max-w-full overflow-hidden whitespace-nowrap rounded border px-1.5 py-2 {{ $look[$cell['state']] }}">{{ \Illuminate\Support\Str::limit($cell['stay']->guest(), 6 * $n) }}</a>
                @elseif ($cell['shut'])<span title="{{ $cell['shut']->why }}" class="block overflow-hidden whitespace-nowrap rounded border px-1.5 py-2 {{ $look['shut'] }}">{{ $n > 1 ? $cell['shut']->why : $words['shut'] }}</span>
                @elseif ($may && $days[$i] >= $today)<a href="{{ $page }}/create?from={{ $days[$i] }}&amp;room={{ $room->id }}" aria-label="{{ __('hotel_stays.calendar.free_at', ['room' => $room->label(), 'day' => Display::date(CarbonImmutable::parse($days[$i]))]) }}" class="block rounded border py-2 text-center hover:border-emerald-600 {{ $look['free'] }}">+</a>
                @else<span class="block rounded border py-2 {{ $look['free'] }}">&nbsp;</span>@endif</td>@php $i += $n; @endphp @endfor</tr>@endforeach
    </tbody></table></div>

    {{-- Phone: a list by day. --}}
    <div class="space-y-2 md:hidden">@foreach ($days as $d)@php $free = $calendar['rooms']->filter(fn ($r) => $calendar['cells'][$r->id][$d]['state'] === 'free')->count(); @endphp
        <details class="card !p-3" @if ($d === ($asked['nights'] ? $asked['from'] : $days[0])) open @endif><summary class="flex cursor-pointer justify-between gap-3"><span class="font-semibold">{{ Display::date(CarbonImmutable::parse($d)) }} <span class="font-normal text-gray-600">{{ $wd($d) }}</span></span><span class="{{ $free === 0 ? 'text-rose-700' : 'text-gray-700' }}">{{ __('hotel_stays.calendar.free_n', ['n' => Display::number($free)]) }}</span></summary>
            <ul class="mt-2 grid grid-cols-2 gap-2 text-sm">@foreach ($calendar['rooms'] as $room)@php $cell = $calendar['cells'][$room->id][$d]; @endphp<li>@if ($cell['stay'])<a href="{{ $page }}/{{ $cell['stay']->id }}" class="block rounded border px-2 py-2 {{ $look[$cell['state']] }}">{{ $room->label() }} · {{ $words[$cell['state']] }}<span class="block truncate text-xs">{{ $cell['stay']->guest() }}</span></a>
                @elseif ($cell['shut'] === null && $may && $d >= $today)<a href="{{ $page }}/create?from={{ $d }}&amp;room={{ $room->id }}" class="block rounded border px-2 py-2 {{ $look['free'] }}">{{ $room->label() }} · {{ $words['free'] }}<span class="block truncate text-xs">{{ $room->type?->name }}</span></a>
                @else<span class="block rounded border px-2 py-2 {{ $look[$cell['state']] }}">{{ $room->label() }} · {{ $words[$cell['state']] }}<span class="block truncate text-xs">{{ $cell['shut']?->why ?? $room->type?->name }}</span></span>@endif</li>@endforeach</ul></details>@endforeach</div>
    @endif
</x-layouts.panel>
