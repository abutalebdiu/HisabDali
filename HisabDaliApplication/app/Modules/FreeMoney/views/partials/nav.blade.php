{{-- M47.03 The pages of wallets. Needs $at (index, withdrawals, fees, rates). Added by hand (batch 29). --}}
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 text-sm print:hidden" aria-label="{{ __('free_money.title') }}">
    @foreach (['index', 'withdrawals', 'fees', 'rates'] as $key)
        <a href="{{ route('panel.free_wallets.'.$key) }}" @if ($key === $at) aria-current="page" @endif @class(['shrink-0 rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('free_money.nav.'.$key) }}</a>
    @endforeach
</nav>
