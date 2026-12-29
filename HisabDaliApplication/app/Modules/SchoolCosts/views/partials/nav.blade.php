{{-- M73.05 The pages of costs. Needs $at (index, report). Added by hand (batch 43). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('school_costs.title') }}">
    @foreach (['index', 'report'] as $key)
        <a href="{{ route('panel.school_costs.'.$key) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('school_costs.nav.'.$key) }}</a>
    @endforeach
    @allowed('education.school.fund.view')<a href="{{ route('panel.funds.index') }}" class="rounded-full border border-gray-200 bg-white px-3 py-1.5 text-gray-600 hover:bg-gray-50">{{ __('school_costs.nav.funds') }}</a>@endallowed
    @allowed('education.school.pay.view')<a href="{{ route('panel.school_pay.index') }}" class="rounded-full border border-gray-200 bg-white px-3 py-1.5 text-gray-600 hover:bg-gray-50">{{ __('school_costs.nav.pay') }}</a>@endallowed
</nav>
