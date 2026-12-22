{{-- M20.02 On the buyer's order page and on their complaint, for one seller's part: disputes about it, or the way to ask HisabDali to decide. Needs $order (ShopOrder) and $part. Added by hand (batch 16). --}}
@php use App\Modules\Disputes\Support\Disputes; @endphp
@foreach (Disputes::of($part) as $row)
    <p class="mt-3 flex flex-wrap items-center gap-2 rounded-xl bg-gray-50 px-4 py-3 text-sm">
        <span class="font-medium text-gray-900">{{ __('dispute.title') }} <span class="font-mono">{{ $row->number }}</span></span> @include('disputes::partials.state', ['dispute' => $row])
        <a href="{{ route('disputes.show', $row->number) }}" class="btn-link ml-auto !px-0">{{ __('dispute.buyer.see') }}</a>
    </p>
@endforeach
@if (Disputes::whyNot($part) === null)
    <p class="mt-3 flex flex-wrap items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <span class="min-w-0 flex-1">{{ __('dispute.buyer.offer') }}</span>
        <a href="{{ route('shop.order.dispute', [$order->number, $part->number]) }}" class="btn-secondary">{{ __('dispute.buyer.ask') }}</a>
    </p>
@endif
