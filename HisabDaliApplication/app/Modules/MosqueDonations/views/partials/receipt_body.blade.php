{{-- M48.02 The rows of a receipt. Needs $layout, $lang, $d, $v, $giver, $project. Added by hand (batch 30). --}}
@php
    use App\Modules\Funds\Support\Funds; use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords;
    $r = fn (string $k) => __('mosque_donations.receipt.'.$k, [], $lang); $box = $d->kind === 'box'; $wide = 'white-space:normal';
@endphp
<table>
    @if ($box)<tr><td>{{ $r('box') }}</td><td class="num" style="{{ $wide }}">{{ $d->box }}</td></tr>
    @else<tr><td>{{ $r('giver') }}</td><td class="num" style="{{ $wide }}">{{ $giver }}</td></tr><tr><td>{{ $r('kind') }}</td><td class="num" style="{{ $wide }}">{{ $d->kindLabel($lang) }}</td></tr>@endif
    <tr class="totals big"><td>{{ $r('sum') }}</td><td class="num">{{ PrintLayout::money($layout, (int) $v->total_paisa) }}</td></tr>
    <tr><td>{{ $r('in_words') }}</td><td class="num" style="{{ $wide }}">{{ MoneyWords::of((int) $v->total_paisa, $lang) }}</td></tr>
    @if ($v->fund_id)<tr><td>{{ $r('fund') }}</td><td class="num" style="{{ $wide }}">{{ Funds::name($v->fund_id) }}</td></tr>@endif
    @if ($project)<tr><td>{{ $r('project') }}</td><td class="num" style="{{ $wide }}">{{ $project }}</td></tr>@endif
    @if ($box)<tr><td>{{ $r('counted') }}</td><td class="num" style="{{ $wide }}">{{ implode(', ', (array) $d->counted_by) }}</td></tr>
        @if ($d->notes)<tr><td>{{ $r('notes') }}</td><td class="num" style="{{ $wide }}">{{ collect($d->notes)->sortKeysDesc()->map(fn ($n, $value) => PrintLayout::num($layout, $value.' × '.$n))->implode(', ') }}</td></tr>@endif
    @endif
    <tr class="totals"><td>{{ $r('by') }}</td><td class="num" style="{{ $wide }}">{{ $d->creator?->name }}</td></tr>
</table>
@unless ($box)<p class="center" style="margin-top:8px">{{ $r('thanks') }}</p>@endunless
