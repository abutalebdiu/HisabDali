{{-- M73.02 One copy of a receipt. The name of the child stands only on this paper, and only when who prints it may see students. Needs $receipt, $lines, $owed, $layout, $r, $school, $may. Added by hand (batch 43). --}}
@php use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords; $lang = $layout['language']; @endphp
<table>
    @foreach ($lines as $of)@php $s = $of->first()->charge->student; @endphp
        <tr><td colspan="2">@if ($may['students'])<strong>{{ $s->label($lang) }}</strong>, @endif{{ $s->plain($lang) }}</td></tr>
        @foreach ($of as $l)<tr><td>{{ $l->charge->label($lang) }}@if (! $school && $l->charge->group) ({{ $l->charge->group->label() }})@endif</td><td class="num">{{ PrintLayout::money($layout, $l->amount_paisa) }}</td></tr>@endforeach
    @endforeach
    <tr class="totals big"><td>{{ $r('total') }}</td><td class="num">{{ PrintLayout::money($layout, $receipt->amount_paisa) }}</td></tr>
    <tr><td>{{ $r('way') }}</td><td class="num" style="white-space:normal">{{ $lang === 'en' ? $receipt->account?->name_en : $receipt->account?->name_bn }}</td></tr>
    @if ($owed > 0)<tr class="totals"><td>{{ $r('owed_label') }}</td><td class="num">{{ PrintLayout::money($layout, $owed) }}</td></tr>@endif
</table>
<p class="muted" style="margin-top:6px">{{ MoneyWords::of($receipt->amount_paisa, $lang) }}</p>
<p class="muted">@if ($may['students']){{ $r('from', ['name' => $receipt->party?->name ?? '']) }} · @endif{{ $r('by', ['name' => $receipt->writer?->name ?? '']) }}</p>
