{{-- M81.09 On the provider's pages of the panel: new bookings are stopped by what the business owes HisabDali, or soon will be. Draws nothing otherwise. Added by hand (batch 23). --}}
@php
    use App\Modules\Commission\Support\SellerLedger; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness;
    $owes = SellerLedger::account(CurrentBusiness::get());
    $words = $owes->isStopped() ? 'stopped' : ($owes->over_since ? 'over' : null);
@endphp
@if ($words)
    <div @class(['mb-4 mt-2 rounded-lg px-4 py-3 text-sm', 'bg-rose-50 text-rose-900' => $words === 'stopped', 'bg-amber-50 text-amber-900' => $words === 'over']) role="status">
        @if ($words === 'stopped')
            <p class="font-medium">{{ __('seller_dues.service.stopped_title') }}</p>
            <p>{{ __('seller_dues.reasons.'.$owes->stop_reason) }} {{ __('seller_dues.service.pay_fixes') }} {{ __('seller_dues.service.order_note') }}</p>
        @else
            <p>{{ __('seller_dues.service.over') }}</p>
        @endif
        @if (Access::allowsAny(['commerce.service.money.view', 'commerce.seller.dues.view']))<p class="mt-1"><a href="{{ route('panel.seller_dues.index') }}" class="font-medium underline">{{ __('seller_dues.service.to_dues') }}</a></p>@endif
    </div>
@endif
