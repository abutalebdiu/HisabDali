{{-- M66.03 The tabs of schools. $at: orders, schools, lists, to_buy or report. Added by hand (batch 39). --}}
@php $tabs = ['orders' => 'panel.school_orders.index', 'schools' => 'panel.schools.index', 'lists' => 'panel.book_lists.index', 'to_buy' => 'panel.school_orders.to_buy', 'report' => 'panel.school_orders.report']; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('school_orders.nav.label') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('school_orders.nav.'.$key) }}</a>@endforeach
</nav>
