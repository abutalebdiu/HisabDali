{{-- M45 Links between the pages of a contractor's projects. Needs $at (projects, progress, profit, settings). Added by hand (batch 28). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'projects' => Access::allows('service.contractor.project.view') ? 'panel.con_projects.index' : null,
        'progress' => Access::allows('service.contractor.project.view') ? 'panel.con_progress.index' : null,
        'profit' => Access::allows('service.contractor.profit.view') ? 'panel.con_profit.index' : null,
        'settings' => Access::allows('service.contractor.project.manage') ? 'panel.con_projects.settings' : null,
    ], fn ($route) => $route !== null && Route::has($route));
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('con_projects.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('con_projects.nav.'.$key) }}</a>
    @endforeach
</nav>
