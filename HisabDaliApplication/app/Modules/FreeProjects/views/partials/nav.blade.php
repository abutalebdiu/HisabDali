{{-- M47 Links between the pages of clients, projects, hours and profit. Needs $at (clients, projects, time, profit, settings). Added by hand (batch 29). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'projects' => Access::allows('service.freelance.project.view') ? 'panel.free_projects.index' : null,
        'clients' => Access::allows('service.freelance.project.view') ? 'panel.free_clients.index' : null,
        'time' => Access::allows('service.freelance.time.record') ? 'panel.free_time.index' : null,
        'profit' => Access::allows('service.freelance.profit.view') ? 'panel.free_profit.index' : null,
        'settings' => Access::allows('service.freelance.project.manage') ? 'panel.free_projects.settings' : null,
    ], fn ($route) => $route !== null && Route::has($route));
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('free_projects.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('free_projects.nav.'.$key) }}</a>
    @endforeach
</nav>
