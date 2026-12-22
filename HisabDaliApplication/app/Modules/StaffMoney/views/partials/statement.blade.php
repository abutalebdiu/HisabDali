{{-- M79.09 The statement of one employee: pay and advances side by side. Needs $book (StaffBook::statement), $from, $to. Added by hand (batch 19). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon;
    $cell = fn (int $v) => $v === 0 ? '—' : Money::signed($v);
@endphp
<table class="table text-sm">
    <thead><tr>@foreach (['date', 'what', 'earned', 'paid', 'owed', 'given', 'back', 'out'] as $key)<th @class(['text-right' => ! in_array($key, ['date', 'what'], true), 'border-l border-gray-200' => $key === 'given'])>{{ __('staff_money.columns.'.$key) }}</th>@endforeach</tr></thead>
    <tbody>
        <tr class="bg-gray-50"><td class="whitespace-nowrap">{{ Display::date(Carbon::parse($from)) }}</td><td>{{ __('staff_money.opening') }}</td><td></td><td></td><td class="text-right font-medium">{{ Money::signed($book['opening']['owed']) }}</td><td class="border-l border-gray-200"></td><td></td><td class="text-right font-medium">{{ Money::signed($book['opening']['out']) }}</td></tr>
        @foreach ($book['rows'] as $row)
            <tr @class(['text-gray-500' => $row['undo']])>
                <td class="whitespace-nowrap">{{ Display::date($row['date']) }}</td><td>@if ($row['undo']){{ __('staff_money.undone') }}: @endif{{ $row['what'] }}</td>
                <td class="whitespace-nowrap text-right">{{ $cell($row['earned']) }}</td><td class="whitespace-nowrap text-right">{{ $cell($row['paid']) }}</td><td class="whitespace-nowrap text-right font-medium">{{ Money::signed($row['owed']) }}</td>
                <td class="whitespace-nowrap border-l border-gray-200 text-right">{{ $cell($row['given']) }}</td><td class="whitespace-nowrap text-right">{{ $cell($row['back']) }}</td><td class="whitespace-nowrap text-right font-medium">{{ Money::signed($row['out']) }}</td>
            </tr>
        @endforeach
        @if ($book['rows'] === [])<tr><td colspan="8" class="text-gray-600">{{ __('staff_money.nothing') }}</td></tr>@endif
    </tbody>
    <tfoot><tr class="border-t-2 border-gray-300 font-semibold"><td class="whitespace-nowrap">{{ Display::date(Carbon::parse($to)) }}</td><td>{{ __('staff_money.closing') }}</td><td class="text-right">{{ $cell($book['sums']['earned']) }}</td><td class="text-right">{{ $cell($book['sums']['paid']) }}</td><td class="text-right">{{ Money::signed($book['closing']['owed']) }}</td><td class="border-l border-gray-200 text-right">{{ $cell($book['sums']['given']) }}</td><td class="text-right">{{ $cell($book['sums']['back']) }}</td><td class="text-right">{{ Money::signed($book['closing']['out']) }}</td></tr></tfoot>
</table>
