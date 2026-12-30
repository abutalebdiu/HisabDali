{{--
    A link into the books: to a voucher, a journal entry or an account, for who
    may open that page; for anybody else the same words without a link, or with
    "hide" nothing at all (words like "See the entry" say nothing by themselves).
    <x-book-link :voucher="$sale->voucher" class="underline">{{ $number }}</x-book-link>
    :voucher a Voucher or its id, :entry a journal entry or its id, :account an
    account or its id; "before" stands before the link and goes with it.
    Added by hand (batch 51).
--}}
@props(['voucher' => null, 'entry' => null, 'account' => null, 'hide' => false, 'before' => ''])
@php
    $may = $voucher !== null ? \App\Modules\Vouchers\Support\VoucherAccess::mayOpen($voucher) : ($entry ?? $account) !== null && \App\Support\Access\Access::allows('core.ledger.account.view');
    $to = ! $may ? null : ($voucher !== null ? route('panel.vouchers.show', $voucher) : ($entry !== null ? route('panel.journal.show', $entry) : route('panel.accounts.show', $account)));
    // Without a link the words keep their place and size, not the looks of a link.
    $plain = implode(' ', array_intersect(explode(' ', (string) $attributes->get('class')), ['block', 'mr-2', 'font-mono', 'font-medium', 'text-xs', 'text-sm', 'line-through', 'text-gray-400']));
@endphp
@if ($to !== null){{ $before }}<a href="{{ $to }}" {{ $attributes }}>{{ $slot }}</a>@elseif (! $hide){{ $before }}<span @if ($plain !== '') class="{{ $plain }}" @endif>{{ $slot }}</span>@endif
