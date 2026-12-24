{{-- M48.04 The two lists of costs. Needs $at (index, projects). Added by hand (batch 30). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('mosque_costs.title') }}">
    @foreach (['index' => 'panel.mosque_costs.index', 'projects' => 'panel.mosque_costs.projects.index'] as $key => $to)
        <a href="{{ route($to) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('mosque_costs.nav.'.$key) }}</a>
    @endforeach
</nav>
