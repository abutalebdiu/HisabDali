{{-- M32.07 The credit book of one business (admin, read only). A mistake is put right with a correction. Added by hand. --}}
@php
    use App\Modules\AiCredits\Support\AiCreditKeys;
@endphp

<x-layouts.admin :title="$business->name">
    @include('ai_credits::partials.nav', ['active' => 'wallets'])
    <a href="{{ route('admin.ai_credit_wallets.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('ai_credit_settings.wallets.title') }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-2 mb-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ $business->name }}</h1>
            <p class="text-sm text-gray-600 mt-0.5">{{ __('ai_credit_grants.balance_now', ['count' => \App\Support\Display::quantity($balance)]) }}</p>
        </div>
        @allowed(AiCreditKeys::ADMIN_UPDATE)
        <a href="{{ route('admin.ai_credit_grants.create', ['business' => $business->id]) }}" class="btn-secondary">{{ __('ai_credit_grants.new') }}</a>
        @endallowed
    </div>

    @include('ai_credits::partials.entries', ['entries' => $entries])
</x-layouts.admin>
