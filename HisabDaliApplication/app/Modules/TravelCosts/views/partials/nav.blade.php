{{-- M44.05 The pages of costs and profit. Needs $at (groups, report, suppliers). Added by hand (batch 28). --}}
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('travel_costs.title') }}">
    @foreach (['groups' => 'index', 'report' => 'report', 'suppliers' => 'suppliers'] as $key => $to)<a href="{{ route('panel.travel_costs.'.$to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('travel_costs.nav.'.$key) }}</a>@endforeach
</nav>
