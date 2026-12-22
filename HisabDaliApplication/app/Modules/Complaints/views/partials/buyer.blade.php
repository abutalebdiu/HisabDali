{{-- M20.01 On the buyer's own order page, for one seller's part: complaints about it, or the form to make one. Needs $order (ShopOrder) and $part. Added by hand (batch 15). --}}
@php
    use App\Modules\Complaints\Models\Complaint; use App\Modules\Complaints\Support\Complaints; use App\Modules\Complaints\Support\ComplaintSettings; use App\Support\Display;
    $made = Complaints::of($part);
    $wrong = old('part') === $part->number && ($errors->has('body') || $errors->has('kind') || $errors->has('photos') || $errors->has('photos.*'));
@endphp
@foreach ($made as $row)
    <p class="mt-3 flex flex-wrap items-center gap-2 rounded-xl bg-gray-50 px-4 py-3 text-sm">
        <span class="font-medium text-gray-900">{{ __('complaint.buyer.'.($row->isOpen() ? 'open' : 'past'), ['number' => $row->number]) }}</span> @include('complaints::partials.state', ['complaint' => $row])
        <a href="{{ route('complaints.show', $row->number) }}" class="btn-link ml-auto !px-0">{{ __('complaint.buyer.see') }}</a>
    </p>
@endforeach
@if (Complaints::whyNot($part) === null)
    <details class="mt-3" @if ($wrong) open @endif>
        <summary class="cursor-pointer text-sm font-medium text-gray-600 hover:text-gray-900">{{ __('complaint.buyer.ask') }}</summary>
        <form method="POST" action="{{ route('shop.order.complaint', [$order->number, $part->number]) }}" enctype="multipart/form-data" class="mt-3 max-w-md space-y-3" novalidate>
            @csrf
            <input type="hidden" name="part" value="{{ $part->number }}">
            <p class="text-sm text-gray-600">{{ __('complaint.buyer.help', ['seller' => Display::number((int) ComplaintSettings::get('seller_hours')), 'hours' => Display::number((int) ComplaintSettings::get('due_hours'))]) }}</p>
            <x-form.select name="kind" :id="'complaint_kind_'.$part->number" :label="__('complaint.fields.kind')" :options="collect(__('complaint.kinds'))->only(Complaint::ORDER_KINDS)->all()" required />
            @include('complaints::partials.words', ['id' => $part->number])
            <button type="submit" class="btn-primary">{{ __('complaint.buyer.send') }}</button>
        </form>
    </details>
@endif
