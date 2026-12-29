{{-- M70.05 The tabs of the orders of buyers. $at: orders, due, to_make or report. Added by hand (batch 42). --}}
@include('factory_goods::partials.nav', ['at' => 'buyers'])
@php $tabs = ['orders' => 'index', 'due' => 'due', 'to_make' => 'to_make', 'report' => 'report']; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('factory_buyers.title') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route('panel.factory_buyers.'.$route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('factory_buyers.nav.'.$key) }}</a>@endforeach
</nav>
