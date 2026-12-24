{{-- M49.01 The paper of a fee, of shares, of a handover or of money given back, and words to copy. Needs what ShareController::receipt gives. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords;
    $l = $layout['language']; $t = fn (string $k, array $v = []) => __('coop_members.receipt.'.$k, $v, $l); $m = fn (int $p) => PrintLayout::money($layout, $p); $n = fn ($v) => PrintLayout::num($layout, $v); $count = abs((int) $row?->count);
@endphp
@section('head')<style>.copy { margin: 12px auto; max-width: 148mm; } .copy textarea, .copy input { width: 100%; font: inherit; padding: 8px; } .copy textarea { min-height: 70px; } @media print { .copy { display: none; } }</style>@endsection
@section('tools')
    @foreach (['a5', 'thermal80'] as $p) @if ($p !== $layout['paper'])<a class="alt" href="{{ route('panel.coop_members.receipt', [$voucher, 'paper' => $p]) }}">{{ $t('papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.coop_members.show', $voucher->party_id) }}">{{ $t('member') }}</a>
@endsection
@unless ($voucher->isPosted()) @section('stamp')<div class="stamp">{{ $t('undone') }}</div>@endsection @endunless
@section('body')
    <table>
        @if ($giver)<tr><td>{{ $t('given_by') }}</td><td class="num" style="white-space:normal;font-weight:600">{{ $giver->name }}</td></tr>@endif
        <tr><td>{{ $t($giver ? 'to' : 'from') }}</td><td class="num" style="white-space:normal;font-weight:600">{{ $voucher->party->name }}</td></tr>
        @if ($number)<tr><td>{{ $t('number') }}</td><td class="num">{{ $n($number) }}</td></tr>@endif
        @if ($sums['fee'] > 0)<tr><td>{{ $t('fee') }}</td><td class="num">{{ $m($sums['fee']) }}</td></tr>@endif
        @if ($sums['shares'] > 0)<tr><td>{{ $count > 0 ? $t('shares', ['n' => $n($count)]) : $t('share_money') }}</td><td class="num">{{ $m($sums['shares']) }}</td></tr>@endif
        @if ($row?->price_paisa && $count > 0)<tr><td>{{ $t('price') }}</td><td class="num">{{ $m($row->price_paisa) }}</td></tr>@endif
        @if ($row?->approved_words)<tr><td>{{ $t('approved') }}</td><td class="num" style="white-space:normal">{{ $row->approved_words }}, {{ PrintLayout::date($layout, $row->approved_on) }}</td></tr>@endif
        @if ($account)<tr><td>{{ $t('account') }}</td><td class="num" style="white-space:normal">{{ $account }}</td></tr>@endif
        @if ($voucher->notes)<tr><td>{{ $t('note') }}</td><td class="num" style="white-space:normal">{{ $voucher->notes }}</td></tr>@endif
        <tr class="totals big"><td>{{ $t('sum') }}</td><td class="num">{{ $m((int) $voucher->total_paisa) }}</td></tr>
    </table>
    <p style="margin-top:8px">{{ $t('words') }}: {{ MoneyWords::of((int) $voucher->total_paisa, $l) }}</p>
    @unless ($account)<p class="muted">{{ $t('no_cash') }}</p>@endunless
    @if ($voucher->creator && $kind !== 'hand')<p class="muted">{{ $t('by') }}: {{ $voucher->creator->name }}</p>@endif
    <div class="signatures"><div>{{ $t('got') }}</div><div>{{ $t('signed') }}</div></div>
    @if ($voucher->isPosted() && $kind === 'take')<div class="copy"><label for="receipt_text">{{ __('coop_members.receipt.copy') }}</label><textarea id="receipt_text" readonly onclick="this.select()">{{ $text }}</textarea></div>@endif
    @if ($mayUndo)<details class="copy"><summary>{{ __('coop_members.receipt.undo') }}</summary><form method="POST" action="{{ route('panel.coop_members.receipt.undo', $voucher) }}">@csrf<p>{{ __('coop_members.receipt.undo_help') }}</p><label for="undo_reason">{{ __('coop_members.fields.reason') }}</label><input id="undo_reason" name="reason" maxlength="250" required> <button type="submit">{{ __('coop_members.receipt.undo') }}</button></form></details>@endif
@endsection
