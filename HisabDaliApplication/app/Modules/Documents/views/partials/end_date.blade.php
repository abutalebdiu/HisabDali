{{--
    M34.04 The end date of one paper as a small coloured label: ended, ends
    soon (documents.expiry.soon_days) or later. Shows nothing without a date.

        @include('documents::partials.end_date', ['document' => $paper])

    Added by hand (batch 11).
--}}
@php
    $endLeft = $document->isRenewed() ? null : $document->daysLeft();
    $endTone = \App\Modules\Documents\Support\ExpiryList::tone($document);
@endphp
@if ($endLeft !== null && $endTone !== 'later')
    <span @class(['inline-block rounded-full px-2 py-0.5 text-xs whitespace-nowrap', 'bg-rose-50 text-rose-700' => $endTone === 'ended', 'bg-amber-50 text-amber-800' => $endTone === 'soon'])>{{ $endLeft < 0 ? __('documents.expiry.over', ['days' => \App\Support\Display::number((string) abs($endLeft))]) : ($endLeft === 0 ? __('documents.expiry.today') : __('documents.expiry.left', ['days' => \App\Support\Display::number((string) $endLeft)])) }}</span>
@endif
