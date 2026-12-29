{{-- M71.01 The pages of orders beside each other. $at: quotes, orders, ready, report. Added by hand (batch 42). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('furniture_orders.nav.label') }}">
    @foreach (['quotes' => 'quotes', 'orders' => 'index', 'ready' => 'ready', 'report' => 'report'] as $key => $route)<a href="{{ route('panel.furniture_orders.'.$route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('furniture_orders.nav.'.$route) }}</a>@endforeach
</nav>
