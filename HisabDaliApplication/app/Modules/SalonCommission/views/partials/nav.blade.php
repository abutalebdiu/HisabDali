{{-- M42.04 Links between the pages of commission. Needs $at (month, rules, payments). Added by hand (batch 26). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('salon_commission.title') }}">
    @foreach (['month' => 'panel.salon_commission.index', 'rules' => 'panel.salon_commission.rules', 'payments' => 'panel.salon_commission.payments'] as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('salon_commission.nav.'.$key) }}</a>
    @endforeach
</nav>
