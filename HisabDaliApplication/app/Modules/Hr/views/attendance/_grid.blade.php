{{-- M79.02 The month of everybody: a short sign for each day and the totals. Needs $employees, $dates, $days, $figures, $off, $links (bool). Added by hand (batch 18). --}}
@php
    use App\Support\Display; use Illuminate\Support\Carbon;
    $totals = ['present', 'late', 'half', 'absent', 'leave', 'holiday', 'not_marked'];
@endphp
<table class="w-full text-xs">
    <thead class="bg-gray-50">
        <tr class="border-b border-gray-200">
            <th class="sticky left-0 bg-gray-50 px-2 py-2 text-left font-medium text-gray-600">{{ __('hr.fields.name') }}</th>
            @foreach ($dates as $date)<th @class(['px-1 py-2 text-center font-medium', 'text-gray-400' => array_key_exists($date, $off), 'text-gray-600' => ! array_key_exists($date, $off)])>{{ Display::number((int) substr($date, 8, 2)) }}</th>@endforeach
            @foreach ($totals as $key)<th class="border-l border-gray-200 px-1.5 py-2 text-right font-medium text-gray-600">{{ __('hr_attendance.figures.'.$key) }}</th>@endforeach
            <th class="border-l border-gray-200 px-1.5 py-2 text-right font-medium text-gray-600">{{ __('hr_attendance.hours_head') }}</th>
            <th class="px-1.5 py-2 text-right font-medium text-gray-600">{{ __('hr_attendance.over_head') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($employees as $employee)
            @php $id = (string) $employee->id; $f = $figures[$id]; @endphp
            <tr class="border-b border-gray-100">
                <td class="sticky left-0 whitespace-nowrap bg-white px-2 py-1.5">@if ($links)<a href="{{ route('panel.hr_attendance.person', [$employee, 'month' => substr($dates[0], 0, 7)]) }}" class="font-medium text-emerald-700 hover:underline">{{ $employee->displayName() }}</a>@else{{ $employee->displayName() }}@endif</td>
                @foreach ($dates as $date)
                    @php $d = $days[$id][$date] ?? null; @endphp
                    <td @class(['px-1 py-1.5 text-center', 'text-emerald-700' => $d && $d['mark'] === 'present', 'text-amber-700 font-medium' => $d && in_array($d['mark'], ['late', 'half'], true), 'text-rose-700 font-semibold' => $d && $d['mark'] === 'absent', 'text-sky-700 font-medium' => $d && $d['mark'] === 'leave', 'text-gray-400' => $d && in_array($d['mark'], ['holiday', null], true)]) @if ($d) title="{{ Display::date(Carbon::parse($date)) }}: {{ __('hr_attendance.marks.'.($d['mark'] ?? 'not_marked')) }}" @endif>{{ $d ? __('hr_attendance.short.'.($d['mark'] ?? 'not_marked')) : '' }}</td>
                @endforeach
                @foreach ($totals as $key)<td class="border-l border-gray-200 px-1.5 py-1.5 text-right">{{ Display::number($f[$key]) }}</td>@endforeach
                <td class="whitespace-nowrap border-l border-gray-200 px-1.5 py-1.5 text-right">{{ Display::digits(sprintf('%d:%02d', intdiv($f['minutes_worked'], 60), $f['minutes_worked'] % 60)) }}</td>
                <td class="whitespace-nowrap px-1.5 py-1.5 text-right">{{ Display::digits(sprintf('%d:%02d', intdiv($f['minutes_over'], 60), $f['minutes_over'] % 60)) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
