{{-- M79.03 Who is away on which day of a month (/panel/hr_leave/calendar). Needs $month, $people, $grid, $off, $dates, $today. Added by hand (batch 19). --}}
@php
    use App\Modules\Hr\Support\MonthClose; use App\Support\Display; use Illuminate\Support\Carbon;
    $first = Carbon::parse($month.'-01');
@endphp
<x-layouts.panel :title="__('hr_leave.calendar.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr_leave.calendar.title') }}: {{ MonthClose::label($month) }}</h1>
    <p class="mb-3 mt-1 text-sm text-gray-600">{{ __('hr_leave.calendar.intro') }}</p>
    @include('hr::partials.nav', ['at' => 'leave'])
    @include('hr_leave::partials.links', ['at' => 'calendar.title'])
    <form method="GET" action="{{ route('panel.hr_leave.calendar') }}" class="card mb-4 flex flex-wrap items-end gap-3">
        <a href="{{ route('panel.hr_leave.calendar', ['month' => $first->copy()->subMonth()->format('Y-m')]) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.month_before') }}">←</a>
        <div><label for="month" class="label">{{ __('hr_attendance.month') }}</label><input type="month" id="month" name="month" value="{{ $month }}" class="input"></div>
        <a href="{{ route('panel.hr_leave.calendar', ['month' => $first->copy()->addMonth()->format('Y-m')]) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.month_after') }}">→</a>
        <button type="submit" class="btn-secondary">{{ __('hr_attendance.open') }}</button>
    </form>
    @if ($people->isEmpty())<p class="card text-gray-600">{{ __('hr_leave.calendar.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="w-full text-xs">
                <thead class="bg-gray-50"><tr class="border-b border-gray-200"><th class="sticky left-0 bg-gray-50 px-2 py-2 text-left font-medium text-gray-600">{{ __('hr.fields.name') }}</th>
                    @foreach ($dates as $date)<th @class(['px-1 py-2 text-center font-medium', 'text-gray-400' => array_key_exists($date, $off), 'text-gray-600' => ! array_key_exists($date, $off), 'bg-emerald-50' => $date === $today])>{{ Display::number((int) substr($date, 8, 2)) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($people as $person)
                        <tr class="border-b border-gray-100"><td class="sticky left-0 whitespace-nowrap bg-white px-2 py-1.5 font-medium">{{ $person->displayName() }}</td>
                            @foreach ($dates as $date)
                                @php $d = $grid[(string) $person->id][$date] ?? null; @endphp
                                <td class="px-0.5 py-1 text-center">@if ($d)<a href="{{ route('panel.hr_leave.show', $d['leave']) }}" title="{{ $d['kind'] }}@if ($d['waiting']) ({{ __('hr_leave.calendar.waiting') }})@endif" @class(['block rounded px-1 py-0.5 font-medium', 'bg-sky-600 text-white' => ! $d['waiting'], 'border border-dashed border-sky-400 text-sky-800' => $d['waiting']])>{{ __('hr_leave.calendar.'.($d['halves'] === 1 ? 'half' : 'whole')) }}</a>@endif</td>
                            @endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.panel>
