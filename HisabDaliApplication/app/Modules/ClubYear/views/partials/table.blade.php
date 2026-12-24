{{-- M51.05 One part of the annual report as a table, for the page and for paper. Needs $part (YearSections), $class of the table, $paper. Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<table class="{{ $class }}"><thead><tr>@foreach ($part['head'] as $i => $label)<th @class(['num' => in_array($i, $part['sums'], true), 'px-3 py-2 font-medium text-gray-600' => ! $paper, 'text-right' => ! $paper && in_array($i, $part['sums'], true), 'text-left' => ! $paper && ! in_array($i, $part['sums'], true)])@if ($paper) style="white-space:normal"@endif>{{ $label }}</th>@endforeach</tr></thead>
    <tbody>@foreach ($part['rows'] as $n => $row)<tr @class(['border-t border-gray-100' => ! $paper, 'font-semibold' => ! $paper && in_array($n, $part['bold'], true)])@if ($paper && in_array($n, $part['bold'], true)) style="font-weight:700"@endif>
        @foreach ($row as $i => $cell)<td @class(['num' => in_array($i, $part['sums'], true), 'px-3 py-2' => ! $paper, 'text-right tabular-nums' => ! $paper && in_array($i, $part['sums'], true)])>{{ is_array($cell) ? Money::signed($cell['m']) : $cell }}</td>@endforeach
    </tr>@endforeach</tbody></table>
