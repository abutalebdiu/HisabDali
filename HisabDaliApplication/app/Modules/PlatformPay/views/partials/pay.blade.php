{{--
    M32.05 Pay one of HisabDali's own bills online, in the panel. Needs $purpose (invoice, sms, ai_credit), $bill, $action (the route of the
    button), $may (open, nothing sent by hand waits) and $permission. Shows how the last try stands, money on its way back, and a button for
    each way that is on; nothing at all while no way is on and nothing was tried. Added by hand (batch 16).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\OnlinePayment; use App\Modules\OnlinePayments\Support\Gateways; use App\Modules\PlatformPay\Support\OwnPayments; use App\Support\Access\Access; use App\Support\Display;
    $tries = OwnPayments::of($purpose, (string) $bill->getKey());
    $last = $tries->first();
    $review = $tries->contains(fn (OnlinePayment $p) => $p->state === OnlinePayment::REVIEW);
    $ways = $may && ! $review && Access::allows($permission) ? Gateways::forFees((int) $bill->total_paisa) : [];
    $backs = $tries->flatMap->refunds;
@endphp
@if ($ways !== [] || $review || $backs->isNotEmpty() || ($may && $last))
    <section class="card {{ $class ?? '' }}" id="pay_online">
        @if ($review)
            <p class="text-sm text-amber-900" role="status">{{ __('platform_pay.review') }}</p>
        @elseif ($may && $last && in_array($last->state, [OnlinePayment::FAILED, OnlinePayment::CANCELLED], true))
            <p class="text-sm font-medium text-red-700" role="status">{{ __('online_payment.buyer.'.$last->state) }}</p>
        @elseif ($may && $last?->state === OnlinePayment::WAITING)
            <p class="text-sm text-amber-900" role="status">{{ __('online_payment.buyer.asking') }}</p>
        @endif
        @foreach ($backs as $back)
            <p class="text-sm text-gray-700">{{ __('platform_pay.back_'.$back->state, ['amount' => Money::show($back->amount_paisa), 'why' => __('platform_pay.back_why.'.$back->reason), 'time' => Display::digits(($back->done_at ?? $back->due_by)->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')), 'ref' => $back->reference]) }}</p>
        @endforeach
        @if ($ways !== [])
            <h2 class="font-semibold">{{ __('platform_pay.title') }}</h2>
            <p class="mb-3 text-sm text-gray-600">{{ __('platform_pay.help') }}</p>
            @error('online')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
            @error('gateway')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
            <form method="POST" action="{{ $action }}" class="flex flex-wrap gap-2">
                @csrf
                @foreach ($ways as $way)
                    <button type="submit" name="gateway" value="{{ $way }}" class="btn-primary">{{ __('online_payment.buyer.pay', ['amount' => Money::show((int) $bill->total_paisa), 'way' => __('site.checkout.payments.'.$way.'.title')]) }}</button>
                @endforeach
            </form>
        @else
            @error('online')<p class="alert-error mt-3" role="alert">{{ $message }}</p>@enderror
        @endif
    </section>
@endif
