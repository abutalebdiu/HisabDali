{{-- M32.07 The businesses' AI credit (admin, read only): totals and one line per business. Added by hand. --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp

<x-layouts.admin :title="__('ai_credit_settings.wallets.title')">
    @include('ai_credits::partials.nav', ['active' => 'wallets'])
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('ai_credit_settings.wallets.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('ai_credit_settings.wallets.intro') }}</p>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-4">
        @foreach ($totals as $key => $n)
            <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('ai_credit_settings.wallets.'.$key) }}</p><p class="text-lg font-semibold mt-1">{{ Display::quantity($n) }}</p></div>
        @endforeach
        <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('ai_credit_settings.wallets.paid') }}</p><p class="text-lg font-semibold mt-1">{{ Money::show($paid) }}</p></div>
    </div>

    <form method="GET" action="{{ route('admin.ai_credit_wallets.index') }}" class="flex gap-2 mb-4 sm:max-w-md" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ai_credit_settings.wallets.search_placeholder') }}" class="input" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($wallets->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('ai_credit_settings.wallets.empty') : __('ui.no_match') }}</p>
    @else
        <ul class="card !p-0 divide-y divide-gray-100">
            @foreach ($wallets as $wallet)
                @if ($wallet->business)
                    <li>
                        <a href="{{ route('admin.ai_credit_wallets.show', $wallet->business) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                            <span class="min-w-0">
                                <span class="block font-medium text-gray-900">{{ $wallet->business->name }}</span>
                                <span class="block text-xs text-gray-500">{{ __('ai_credit_settings.wallets.changed_on', ['date' => Display::date($wallet->updated_at)]) }}</span>
                            </span>
                            <span class="shrink-0 font-semibold">{{ Display::quantity($wallet->balance) }}</span>
                        </a>
                    </li>
                @endif
            @endforeach
        </ul>

        <div class="mt-4">{{ $wallets->links() }}</div>
    @endif
</x-layouts.admin>
