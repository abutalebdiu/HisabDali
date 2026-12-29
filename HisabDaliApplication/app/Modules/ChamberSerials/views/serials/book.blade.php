{{-- M76.01 Appointments for later days: how many are taken by day and sitting, and the list of one day. Needs what ChamberSerialController::dayPage gives, with $days, $taken. Added by hand (batch 44). --}}
@php use App\Modules\ChamberSerials\Support\Hours; use App\Support\Display; $w = fn (string $k, array $v = []) => __('chamber_serials.'.$k, $v); $more = ['names' => $names, 'record' => $record, 'fees' => $fees, 'sms' => $sms, 'today' => $today]; @endphp
<x-layouts.panel :title="$w('nav.book')">
    <h1 class="mb-2 text-xl font-semibold sm:text-2xl">{{ $w('nav.book') }}</h1>
    @include('chamber_serials::partials.nav', ['at' => 'book'])
    @include('chamber_places::partials.choose')
    <ul class="mb-4 flex max-w-3xl gap-2 overflow-x-auto pb-2">@foreach ($days as $d => $list)
        @php $n = 0; foreach ($taken as $k => $c) { str_starts_with($k, $d.' ') && $n += $c; } $on = $list->reject(fn ($x) => $x->off); $max = $on->isNotEmpty() && $on->every(fn ($x) => $x->max !== null) ? $on->sum('max') : null; @endphp
        <li class="shrink-0"><a href="{{ route('panel.chamber_serials.book', ['day' => $d]) }}" @if ($d === $day) aria-current="date" @endif @class(['block min-w-24 rounded-lg border px-3 py-2 text-center text-sm', 'border-emerald-600 bg-emerald-50' => $d === $day, 'border-gray-200' => $d !== $day, 'text-gray-500' => $on->isEmpty() && $any])><span class="block font-medium">{{ __('chamber_hours.weekdays.'.Hours::weekday($d)) }}</span><span class="block">{{ Display::digits(substr($d, 8, 2).'-'.substr($d, 5, 2)) }}</span><span class="block text-xs">{{ $list->isNotEmpty() && $on->isEmpty() ? $w('is_off') : ($max !== null ? $w('of', ['n' => Display::number($n), 'max' => Display::number($max)]) : $w('taken_n', ['n' => Display::number($n)])) }}</span></a></li>@endforeach</ul>
    <h2 class="mb-2 font-semibold">{{ Hours::dayText($day) }}</h2>
    @if ($record && $day >= $today && ($place === null || $place->isActive()))<details class="card mb-4 max-w-3xl" @if ($errors->any() || $patient !== null) open @endif><summary class="cursor-pointer text-lg font-semibold text-emerald-800">+ {{ $w('give') }}</summary><div class="mt-3">@include('chamber_serials::partials.give', ['came' => 'phone', 'choose' => true])</div></details>@endif
    <div class="max-w-3xl space-y-4">
        @if ($sittings->isEmpty())<p class="card text-gray-600">{{ $w($any ? 'no_hours_day' : 'none') }}</p>@endif
        @foreach ($sittings as $s)<section class="card !p-0"><div class="px-4 py-3"><p class="font-semibold">{{ $s->until !== null ? Hours::span($s->from, $s->until) : ($s->from === '' ? $w('no_time') : $w('old_time', ['time' => Hours::clock($s->from)])) }}@if ($s->off) · <span class="text-amber-800">{{ $w('is_off') }}@if ($s->why): {{ $s->why }}@endif</span>@endif</p>
            <p class="text-sm text-gray-600">{{ $s->max !== null ? $w('taken_of', ['n' => Display::number($s->taken), 'max' => Display::number($s->max)]) : $w('taken_n', ['n' => Display::number($s->taken)]) }}</p></div>
            @if ($s->serials->isNotEmpty())<ul class="divide-y divide-gray-100 border-t border-gray-100">@foreach ($s->serials as $x)@include('chamber_serials::partials.row', $more + ['serial' => $x, 'minutes' => $s->minutes])@endforeach</ul>@endif</section>@endforeach
    </div>
    <p class="mt-3 text-sm"><a href="{{ route('panel.chamber_serials.print', array_filter(['day' => $day, 'place' => $place?->getKey()])) }}" class="btn-link !px-0">{{ $w('print') }}</a></p>
</x-layouts.panel>
