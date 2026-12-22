{{-- M17.08 On the buyer's own order page: another weight or price that needs their yes. Needs $part. Added by hand (batch 14). --}}
@php
    use App\Modules\OrderChanges\Support\OrderChanges; use App\Support\Display;
    $change = $part->isOpen() ? OrderChanges::current($part) : null;
    $number = $part->shopOrder?->number;
@endphp
@if ($change !== null && $number !== null)
    <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950" role="alert">
        <p class="text-base font-semibold">{{ __('order_change.buyer_title') }}</p>
        @include('order_changes::partials.rows', ['change' => $change, 'order' => $part])
        <p class="mt-2">{{ __('order_change.buyer_until', ['time' => Display::digits($change->answer_by->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}</p>
        <form method="POST" action="{{ route('shop.order.change', [$number, $part->number]) }}" class="mt-3 flex flex-wrap gap-2">
            @csrf
            <button type="submit" name="answer" value="yes" class="btn-primary h-10">{{ __('order_change.yes') }}</button>
            <button type="submit" name="answer" value="no" class="btn-secondary h-10">{{ __('order_change.no') }}</button>
        </form>
    </div>
@endif
