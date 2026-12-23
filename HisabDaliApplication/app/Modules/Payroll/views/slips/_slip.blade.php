{{-- M79.07 The figures of one slip, for the screen and for paper. Needs $slip (Payslips::data). Plain table: the paper page has no other styles. Added by hand (batch 19). --}}
@php $s = fn (string $k) => __('payroll.slip.'.$k, [], $slip['lang']); $rows = max(count($slip['earn']), count($slip['cuts'])); @endphp
<table class="slip-table table">
    <thead><tr><th>{{ $s('earned') }}</th><th class="num text-right"></th><th>{{ $s('off') }}</th><th class="num text-right"></th></tr></thead>
    <tbody>
        @for ($i = 0; $i < $rows; $i++)
            <tr>
                @foreach (['earn', 'cuts'] as $side)
                    @php $item = $slip[$side][$i] ?? null; @endphp
                    <td>@if ($item){{ $item['name'] }}@if ($item['note'] !== '') <small class="muted text-gray-500">{{ $item['note'] }}</small>@endif @endif</td><td class="num text-right whitespace-nowrap">{{ $item['amount'] ?? '' }}</td>
                @endforeach
            </tr>
        @endfor
        <tr class="sum font-medium"><td>{{ $s('gross') }}</td><td class="num text-right whitespace-nowrap">{{ $slip['gross'] }}</td><td>{{ $s('off_all') }}</td><td class="num text-right whitespace-nowrap">{{ $slip['off'] }}</td></tr>
        <tr class="net font-semibold"><td colspan="3">{{ $s('net') }}</td><td class="num text-right whitespace-nowrap">{{ $slip['net'] }}</td></tr>
    </tbody>
</table>
@if ($slip['days'] !== [])<p class="days muted mt-2 text-sm text-gray-600">{{ $s('days') }}: {{ collect($slip['days'])->map(fn ($d) => $d['name'].' '.$d['value'])->join(' · ') }}</p>@endif
@if ($slip['fund'] ?? null)<p class="days muted mt-2 text-sm text-gray-600">{{ $slip['fund'] }}</p>@endif
