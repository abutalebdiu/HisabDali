{{-- M79.03 Everybody: left of the year's allowance for each kind. Needs $employees, $kinds, $balances, $links (bool). Added by hand (batch 19). --}}
@php use App\Modules\HrLeave\Support\LeaveBook; use App\Support\Display; @endphp
<table class="table">
    <thead>
        <tr><th rowspan="2">{{ __('hr.fields.name') }}</th>@foreach ($kinds as $kind)<th colspan="{{ $kind->days_a_year === null && $kind->worked_days === null ? 1 : 3 }}" class="border-l border-gray-200 text-center">{{ $kind->name }}</th>@endforeach</tr>
        <tr>@foreach ($kinds as $kind)
            @if ($kind->days_a_year === null && $kind->worked_days === null)<th class="border-l border-gray-200 text-right">{{ __('hr_leave.balance.used') }}</th>
            @else<th class="border-l border-gray-200 text-right">{{ __('hr_leave.balance.given') }}</th><th class="text-right">{{ __('hr_leave.balance.used') }}</th><th class="text-right">{{ __('hr_leave.balance.left') }}</th>@endif
        @endforeach</tr>
    </thead>
    <tbody>
        @foreach ($employees as $employee)
            <tr>
                <td class="whitespace-nowrap">@if ($links)<a href="{{ route('panel.hr_leave.balances.person', $employee) }}" class="font-medium text-emerald-700 hover:underline">{{ $employee->displayName() }}</a>@else{{ $employee->displayName() }}@endif<span class="block text-xs text-gray-500">{{ Display::digits($employee->number) }}</span></td>
                @foreach ($kinds as $kind)
                    @php $b = $balances[(string) $employee->id][(string) $kind->id]; @endphp
                    @if ($b['left'] === null)<td class="border-l border-gray-100 text-right">{{ LeaveBook::show($b['used']) }}</td>
                    @else<td class="border-l border-gray-100 text-right">{{ LeaveBook::show($b['given'] + $b['carried'] + $b['adjusted']) }}</td><td class="text-right">{{ LeaveBook::show($b['used']) }}</td><td @class(['text-right font-semibold', 'text-rose-700' => $b['left'] < 0])>{{ LeaveBook::show($b['left']) }}</td>@endif
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
