{{-- M76.02 One copy of a receipt. The name of the patient stands only on this paper, and only when who prints it may see names. Needs $fee, $name, $layout, $r. Added by hand (batch 44). --}}
@php use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords; $lang = $layout['language']; @endphp
<table>
    @if ($name)<tr><td>{{ $r('name') }}</td><td class="num"><strong>{{ $name }}</strong></td></tr>@endif
    <tr><td>{{ $r('serial') }}</td><td class="num">{{ $fee->serial->plain($lang) }}</td></tr>
    <tr><td>{{ $r('visit') }}</td><td class="num">{{ $fee->kindLabel($lang) }}</td></tr>
    @if ($fee->less_paisa > 0)<tr><td>{{ $r('fee') }}</td><td class="num">{{ PrintLayout::money($layout, $fee->gross_paisa) }}</td></tr><tr><td>{{ $r('less') }}</td><td class="num">{{ PrintLayout::money($layout, $fee->less_paisa) }}</td></tr>@endif
    <tr class="totals big"><td>{{ $r('total') }}</td><td class="num">{{ PrintLayout::money($layout, $fee->paid_paisa) }}</td></tr>
    @if ($fee->account)<tr><td>{{ $r('way') }}</td><td class="num" style="white-space:normal">{{ $lang === 'en' ? $fee->account->name_en : $fee->account->name_bn }}</td></tr>@endif
</table>
<p class="muted" style="margin-top:6px">{{ $fee->paid_paisa > 0 ? MoneyWords::of($fee->paid_paisa, $lang) : $r('free') }}</p>
<div class="signatures"><div style="border:0"></div><div>{{ $r('sign') }}</div></div>
