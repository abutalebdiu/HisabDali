{{-- M17.08 The buyer has not answered yet: nothing goes on until then. Needs $change, $order, $canMove. Added by hand (batch 14). --}}
@php use App\Support\Display; @endphp
<section class="card border-amber-200 bg-amber-50 text-sm text-amber-950">
    <h2 class="font-semibold">{{ __('order_change.waits_title') }}</h2>
    @include('order_changes::partials.rows', ['change' => $change, 'order' => $order])
    <p class="mt-2">{{ __('order_change.waits_until', ['time' => Display::digits($change->answer_by->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}</p>
    @if ($canMove)<form method="POST" action="{{ route('panel.seller_orders.change.withdraw', $order) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ __('order_change.withdraw') }}</button></form>@endif
</section>
