{{-- M77.02 One copy of a bill on paper. The name of the patient stands only here, and only when who prints it may see names while the gate is open. Needs $bill, $sums, $name, $layout, $r. Added by hand (batch 45). --}}
@php use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords; $lang = $layout['language']; $at = $bill->ready_by?->timezone('Asia/Dhaka'); @endphp
<table>
    @if ($name)<tr><td>{{ $r('name') }}</td><td class="num" style="white-space:normal"><strong>{{ $name }}</strong></td></tr>@endif
    @foreach ($bill->lines as $line)@continue($bill->isOpen() && ! $line->isOn())<tr><td>{{ $line->name }}</td><td class="num">{{ PrintLayout::money($layout, $line->price_paisa) }}</td></tr>@endforeach
    @if ($sums['less'] > 0)<tr class="totals"><td>{{ $r('gross') }}</td><td class="num">{{ PrintLayout::money($layout, $sums['gross']) }}</td></tr><tr><td>{{ $r('less') }}</td><td class="num">{{ PrintLayout::money($layout, $sums['less']) }}</td></tr>@endif
    <tr class="totals big"><td>{{ $r('net') }}</td><td class="num">{{ PrintLayout::money($layout, $sums['net']) }}</td></tr>
    <tr><td>{{ $r('paid') }}</td><td class="num">{{ PrintLayout::money($layout, $sums['paid']) }}</td></tr>
    <tr class="big"><td>{{ $r('owed') }}</td><td class="num">{{ PrintLayout::money($layout, $sums['owed']) }}</td></tr>
</table>
@if ($sums['paid'] > 0)<p class="muted" style="margin-top:6px">{{ $r('paid') }}: {{ MoneyWords::of($sums['paid'], $lang) }}</p>@endif
@if ($bill->isOpen() && $at)<p class="muted" style="margin-top:4px">{{ $r('ready_by', ['at' => PrintLayout::date($layout, $at).', '.PrintLayout::num($layout, $at->format('h:i A'))]) }}</p>@endif
<div class="signatures"><div style="border:0"></div><div>{{ $r('sign') }}</div></div>
