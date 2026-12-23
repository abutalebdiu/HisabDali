{{-- M28.02 Links between the weather and its alerts. Needs $at (key of the page). Added by hand (batch 25). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'weather' => Route::has('panel.weather.index') ? 'panel.weather.index' : null,
        'index' => 'panel.crop_alerts.index',
        'agenda' => Access::allows('agri.crop_cycle.schedule.view') ? 'panel.crop_alerts.agenda' : null,
        'settings' => Access::allows('agri.weather.alert.manage') ? 'panel.crop_alerts.settings' : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('crop_alerts.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('crop_alerts.nav.'.$key) }}</a>
    @endforeach
</nav>
