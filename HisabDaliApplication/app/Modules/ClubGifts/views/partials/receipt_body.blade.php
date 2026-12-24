{{-- M51.02 The rows of a receipt. Needs $layout, $lang, $g, $v, $project. Added by hand (batch 31). --}}
@php
    use App\Modules\ClubGifts\Support\GiftList; use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords;
    $r = fn (string $k) => __('club_gifts.receipt.'.$k, [], $lang); $wide = 'white-space:normal';
@endphp
<table>
    <tr><td>{{ $r('giver') }}</td><td class="num" style="{{ $wide }}">{{ GiftList::giver($g, $lang) }}</td></tr>
    <tr><td>{{ $r('kind') }}</td><td class="num" style="{{ $wide }}">{{ $g->kindLabel($lang) }}</td></tr>
    <tr class="totals big"><td>{{ $r('sum') }}</td><td class="num">{{ PrintLayout::money($layout, (int) $v->total_paisa) }}</td></tr>
    <tr><td>{{ $r('in_words') }}</td><td class="num" style="{{ $wide }}">{{ MoneyWords::of((int) $v->total_paisa, $lang) }}</td></tr>
    @if ($project)<tr><td>{{ $r('project') }}</td><td class="num" style="{{ $wide }}">{{ $project }}</td></tr>@endif
    <tr class="totals"><td>{{ $r('by') }}</td><td class="num" style="{{ $wide }}">{{ $g->creator?->name }}</td></tr>
</table>
<p class="center" style="margin-top:8px">{{ $r('thanks') }}</p>
