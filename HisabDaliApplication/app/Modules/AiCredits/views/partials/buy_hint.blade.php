{{--
    M32.07 One line for the pages that make AI drafts, when this month's free
    drafts are used up: how much credit is left, or that there is not enough,
    with the way to buy. Shows nothing while free drafts are left. Added by hand.

    @include('ai_credits::partials.buy_hint', ['feature' => 'entry_draft'])
--}}
@php
    $creditBusiness = \App\Support\Access\CurrentBusiness::get();
    $creditNeeded = $creditBusiness && \App\Modules\Ai\Support\AiUsage::moduleOn($creditBusiness) && \App\Modules\Ai\Support\AiUsage::remaining($creditBusiness) === 0;
@endphp
@if ($creditNeeded)
    @php
        $creditLeft = \App\Modules\AiCredits\Support\AiCreditWallet::balance($creditBusiness);
        $creditCost = \App\Modules\AiCredits\Support\AiCreditSettings::cost($feature ?? null);
        $creditEnough = $creditLeft >= $creditCost;
    @endphp
    <div @class(['flex flex-wrap items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm', 'bg-sky-50 text-sky-900' => $creditEnough, 'bg-amber-50 text-amber-900' => ! $creditEnough]) role="status">
        <span>{{ __($creditEnough ? 'ai_credits.hint.on_credit' : 'ai_credits.hint.not_enough', ['cost' => \App\Support\Display::number($creditCost), 'left' => \App\Support\Display::quantity($creditLeft)]) }}</span>
        @allowed('core.billing.ai_credit.view')
        <a href="{{ route('panel.ai_credits.index') }}" class="btn-link !px-0">{{ __('ai_credits.hint.buy') }}</a>
        @endallowed
    </div>
@endif
