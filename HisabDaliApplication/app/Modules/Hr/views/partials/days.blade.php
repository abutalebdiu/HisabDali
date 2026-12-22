{{-- M79.02 A month day by day. Needs $days (AttendanceBook::days of one employee), $link (fn (day) => address or null). Added by hand (batch 18). --}}
@php use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<table class="table">
    <thead><tr><th>{{ __('hr_attendance.day') }}</th><th>{{ __('hr_attendance.mark') }}</th><th>{{ __('hr_attendance.in') }}</th><th>{{ __('hr_attendance.out') }}</th><th class="text-right">{{ __('hr_attendance.worked') }}</th><th></th></tr></thead>
    <tbody>
        @foreach ($days as $day => $d)
            @php $date = Carbon::parse($day); $url = $link($day); @endphp
            <tr>
                <td class="whitespace-nowrap">{{ Display::date($date) }} <span class="text-xs text-gray-500">{{ __('hr_attendance.week.'.strtolower($date->format('D'))) }}</span></td>
                <td>@include('hr::partials.mark', ['mark' => $d['mark']]) @if ($d['from'] === 'labour')<span class="text-xs text-gray-500">{{ __('hr_attendance.labour.short') }}</span>@endif</td>
                <td>{{ Display::digits((string) ($d['in'] ?? '')) ?: '—' }}</td><td>{{ Display::digits((string) ($d['out'] ?? '')) ?: '—' }}</td>
                <td class="whitespace-nowrap text-right">{{ $d['worked'] ? __('hr_attendance.hours', ['h' => Display::number(intdiv($d['worked'], 60)), 'm' => Display::number($d['worked'] % 60)]) : '—' }}@if ($d['over'])<span class="block text-xs text-emerald-700">+{{ Display::number($d['over']) }} {{ __('hr_attendance.minutes') }}</span>@endif @if ($d['late'])<span class="block text-xs text-amber-800">{{ __('hr_attendance.late_by', ['count' => Display::number($d['late'])]) }}</span>@endif</td>
                <td class="text-right">@if ($url)<a href="{{ $url }}" class="btn-link print:hidden">{{ __('ui.view') }}</a>@endif</td>
            </tr>
        @endforeach
    </tbody>
</table>
