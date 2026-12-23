{{-- M42.03 Links between packages, cards and the list of offers. Needs $at. Added by hand (batch 26). --}}
@php $links = ['packages' => 'panel.salon_packages.index', 'cards' => 'panel.salon_packages.cards.index', 'plans' => 'panel.salon_plans.index']; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('salon_packages.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('salon_packages.nav.'.$key) }}</a>
    @endforeach
</nav>
