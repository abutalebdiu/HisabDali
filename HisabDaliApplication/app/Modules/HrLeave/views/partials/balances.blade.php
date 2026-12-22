{{-- M79.03 What one person may take and has left in a year. Needs $kinds, $balances (kind id => …). Added by hand (batch 19). --}}
@php use App\Modules\HrLeave\Support\LeaveBook; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<table class="table">
    <thead><tr><th>{{ __('hr_leave.fields.kind_id') }}</th>@foreach (['given', 'carried', 'adjusted', 'used', 'waiting', 'left'] as $key)<th class="text-right">{{ __('hr_leave.balance.'.$key) }}</th>@endforeach</tr></thead>
    <tbody>
        @foreach ($kinds as $kind)
            @php $b = $balances[(string) $kind->id]; @endphp
            <tr>
                <td>{{ $kind->name }}<span class="block text-xs text-gray-500">{{ __('hr_leave.show.'.($kind->paid ? 'paid' : 'unpaid')) }}@if ($b['opens_on']) · {{ __('hr_leave.balance.opens', ['day' => Display::date(Carbon::parse($b['opens_on']))]) }}@endif</span></td>
                <td class="text-right">{{ $b['given'] === null ? '—' : LeaveBook::show($b['given']) }}</td>
                @foreach (['carried', 'adjusted', 'used', 'waiting'] as $key)<td class="text-right">{{ $b[$key] === 0 ? '—' : LeaveBook::show($b[$key]) }}</td>@endforeach
                <td @class(['text-right font-semibold', 'text-rose-700' => $b['left'] !== null && $b['left'] < 0])>{{ $b['left'] === null ? __('hr_leave.balance.no_limit') : LeaveBook::show($b['left']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
