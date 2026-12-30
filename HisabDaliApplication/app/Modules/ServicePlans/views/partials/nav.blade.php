{{-- M81.16 Links between the packages and the contracts of a provider. Needs $at. Added by hand (batch 48). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('service_contracts.title') }}">
    @foreach (['contracts' => 'panel.service_contracts.index', 'plans' => 'panel.service_plans.index'] as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('service_contracts.panel.'.$key) }}</a>
    @endforeach
</nav>
