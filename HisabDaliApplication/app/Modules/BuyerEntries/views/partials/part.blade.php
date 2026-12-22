{{--
    M17.06 One part of the buyer's order in their own books, for the buyer's
    order page: where it will be or was written with a link, what went wrong
    with "try again", or a small form to write it now. Shows nothing to a
    visitor, to anybody but the buyer, or for an order that came to nothing.
    Needs $part (SellerOrder). Added by hand (batch 13).
--}}
@php
    use App\Modules\BuyerEntries\Models\BuyerEntry;
    use App\Modules\BuyerEntries\Models\BuyerEntryReturn;
    use App\Modules\BuyerEntries\Support\BuyerEntries;
    $me = auth()->user();
    $own = $me !== null && (string) $part->buyer_user_id === (string) $me->getKey() && ! $part->isLost();
    $entry = $own ? BuyerEntries::of($part) : null;
    $failed = $entry?->state === BuyerEntry::FAILED;
    $books = $own && $part->isSold() && ($entry === null || $failed || $entry->state === BuyerEntry::WANTED) ? BuyerEntries::choices($me) : [];
    unset($books[(string) $part->business_id]);
    $where = $entry === null ? [] : ['business' => $entry->buyerBusiness?->name ?? '', 'kind' => __('buyer_entries.kinds.'.$entry->kind)];
    $to = $own && $part->shopOrder ? [$part->shopOrder->number, $part->number] : null;
@endphp
@if ($own && $to && ($entry !== null || $books !== []))
    <section class="mt-3 rounded-xl border border-gray-200 bg-gray-50 p-3 text-sm" data-buyer-books>
        <h3 class="font-semibold text-gray-900">{{ __('buyer_entries.title') }}</h3>

        @if ($entry?->state === BuyerEntry::WANTED && ! $part->isSold())
            <p class="mt-1 text-gray-600">{{ __('buyer_entries.will_write', $where) }}</p>
        @elseif ($entry?->state === BuyerEntry::WRITTEN || $entry?->state === BuyerEntry::REVERSED)
            <p class="mt-1 text-gray-600">
                {{ __($entry->state === BuyerEntry::REVERSED ? ($entry->voucher_id ? 'buyer_entries.reversed' : 'buyer_entries.nothing_to_write') : ($entry->voucher?->isPosted() ? 'buyer_entries.written' : 'buyer_entries.undone_by_hand'), $where) }}
                @if ($entry->voucher)<a class="font-medium text-emerald-700 hover:underline" href="{{ $entry->voucherUrl() }}">{{ $entry->voucher->number }}</a>@endif
            </p>
            @foreach (BuyerEntries::returns($part) as $return)
                @if ($return->state === BuyerEntryReturn::DONE && $return->voucher)
                    <p class="mt-1 text-gray-600">{{ __('buyer_entries.return_written', ['number' => $return->voucher->number]) }}</p>
                @elseif ($return->state === BuyerEntryReturn::FAILED)
                    <p class="mt-1 text-amber-800">{{ __('buyer_entries.return_failed') }} {{ $return->error }}</p>
                    @php $failed = true; @endphp
                @endif
            @endforeach
        @elseif ($failed)
            <p class="mt-1 text-amber-800">{{ __('buyer_entries.failed', $where) }} {{ $entry->error }}</p>
        @endif

        @if ($entry !== null && $part->isSold() && ($failed || $entry->state === BuyerEntry::WANTED))
            <form method="POST" action="{{ route('account.order_books.retry', $to) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary h-10">{{ __('buyer_entries.retry') }}</button></form>
        @endif

        @if ($books !== [])
            <form method="POST" action="{{ route('account.order_books.store', $to) }}" class="mt-2 flex flex-wrap items-end gap-2">
                @csrf
                <div class="min-w-0 flex-1">
                    <label for="book_{{ $part->number }}" class="label">{{ __($entry === null ? 'buyer_entries.write_now' : 'buyer_entries.write_elsewhere') }}</label>
                    <select id="book_{{ $part->number }}" name="book" required class="input h-11">
                        <option value="">{{ __('buyer_entries.pick') }}</option>
                        @foreach ($books as $id => $book)
                            <optgroup label="{{ $book['name'] }}">
                                @foreach ($book['kinds'] as $kind)<option value="{{ $id }}:{{ $kind }}">{{ __('buyer_entries.kinds.'.$kind) }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('book')<p class="error">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="btn-primary h-11">{{ __('buyer_entries.write') }}</button>
            </form>
        @endif
        <p class="mt-2 text-xs text-gray-500">{{ __('buyer_entries.private') }}</p>
    </section>
@endif
