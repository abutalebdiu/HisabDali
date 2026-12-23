{{--
    M81.09 Pay what is left of a bill online, on the buyer's page of a booking. Needs $bill (ServiceBill, with booking). Shows how the last
    try stands, money on its way back, where the money is, and a button for each way that is on; nothing at all while online payment is off
    and nothing was tried. Added by hand (batch 23).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\OnlinePayment; use App\Modules\OnlinePayments\Models\PaymentHold; use App\Modules\OnlinePayments\Support\Holds; use App\Modules\ServiceBills\Support\BillOnline;
    use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Support\Display;
    $tries = BillOnline::of($bill);
    $last = $tries->first();
    $review = $tries->contains(fn (OnlinePayment $p) => $p->state === OnlinePayment::REVIEW);
    $ways = $bill->isOpen() && ! $review && ServiceSettings::get('online_on') ? BillOnline::ways($bill) : [];
    $backs = $tries->flatMap(fn (OnlinePayment $p) => $p->refunds->each(fn ($r) => $r->setRelation('payment', $p)));
    $hold = $tries->contains(fn (OnlinePayment $p) => $p->isPaid()) ? Holds::ofBill($bill) : null;
    $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
@endphp
@if ($ways !== [] || $review || $backs->isNotEmpty() || $hold || ($bill->isOpen() && $last))
    <div class="mt-4 space-y-2 rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm" id="pay_online">
        @if ($review)
            <p class="font-medium text-amber-900" role="status">{{ __('service_online.review') }}</p>
        @elseif ($bill->isOpen() && $last && in_array($last->state, [OnlinePayment::FAILED, OnlinePayment::CANCELLED], true))
            <p class="font-medium text-red-700" role="status">{{ __('service_online.'.$last->state) }}</p>
        @elseif ($bill->isOpen() && $last?->state === OnlinePayment::WAITING)
            <p class="text-amber-900" role="status">{{ __('service_online.asking') }}</p>
        @endif
        @foreach ($backs as $back)
            <p class="text-gray-700">{{ __('service_online.back_'.$back->state, ['amount' => Money::show($back->amount_paisa), 'why' => $back->reasonText(), 'time' => $time($back->done_at ?? $back->due_by), 'ref' => $back->reference]) }}</p>
        @endforeach
        @if ($hold)
            @if ($hold->state === PaymentHold::HELD && $hold->release_from?->isFuture())<p class="text-gray-800">{{ __('service_online.kept', ['amount' => Money::show($hold->left()), 'day' => $time($hold->release_from)]) }}</p>@endif
            @if ($hold->payment->txn_id)<p class="text-xs text-gray-600">{{ $hold->payment->gatewayLabel() }}, {{ __('service_online.txn') }}: <span class="break-all font-mono">{{ $hold->payment->txn_id }}</span></p>@endif
        @endif
        @if ($ways !== [])
            <h3 class="text-base font-semibold text-gray-900">{{ __('service_online.title') }}</h3>
            <form method="POST" action="{{ route('services.booking.pay', $bill->booking->number) }}" class="grid gap-2 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="kind" value="{{ $bill->kind }}">
                @foreach ($ways as $way)
                    <button type="submit" name="gateway" value="{{ $way }}" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-5 py-2 text-base font-semibold text-white hover:bg-teal-700">{{ __('service_online.pay', ['amount' => Money::show($bill->left()), 'way' => __('site.checkout.payments.'.$way.'.title')]) }}</button>
                @endforeach
            </form>
            <p class="text-xs text-gray-600">{{ __('service_online.or_hand') }} {{ __('service_online.help') }}</p>
        @endif
    </div>
@endif
