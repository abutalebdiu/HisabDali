{{--
    M28.02 The work of the next 14 days with the weather beside it
    (/panel/weather/calendar). Needs what Agenda::of() gives, and $today.
    Added by hand (batch 25).
--}}
@php use App\Modules\CropAlerts\Support\AlertWords; use App\Support\Access\Access; @endphp
<x-layouts.panel :title="__('crop_alerts.agenda.title')">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('crop_alerts.agenda.title') }}</h1>
        <a href="{{ route('panel.crop_alerts.agenda', ['print' => 1]) }}" class="btn-link" target="_blank" rel="noopener">{{ __('crop_alerts.agenda.print') }}</a>
    </div>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('crop_alerts.agenda.intro') }}</p>
    @include('crop_alerts::partials.nav', ['at' => 'agenda'])
    @include('crop_alerts::agenda._notes')

    @if ($late !== [])
        <section class="card mb-4 !p-4" aria-labelledby="late-title">
            <h2 id="late-title" class="font-semibold text-rose-700">{{ __('crop_alerts.agenda.late') }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($late as $task)@include('crop_alerts::agenda._task', ['links' => true])@endforeach</ul>
        </section>
    @endif

    @if ($count === 0)
        <p class="card mb-4 text-gray-600">{{ __('crop_alerts.agenda.empty') }} @if (Access::allows('agri.crop_cycle.cycle.view'))<a href="{{ route('panel.crop_cycles.index') }}" class="underline">{{ __('crop_alerts.agenda.crops') }}</a>@endif</p>
    @endif

    <ol class="card divide-y divide-gray-100 p-0">
        @foreach ($days as $one)
            <li @class(['px-4 py-3', 'bg-emerald-50' => $one['date'] === $today])>
                <div class="sm:flex sm:items-baseline sm:justify-between sm:gap-3">
                    <p @class(['font-semibold', 'text-gray-500' => $one['tasks'] === [] && $one['date'] !== $today])>{{ AlertWords::day($one['date'], $today) }}</p>
                    <div class="sm:text-right">@include('crop_alerts::agenda._sky', ['sky' => $one['sky'], 'many' => count($one['sky']) > 1])</div>
                </div>
                @if ($one['tasks'] !== [])<ul class="divide-y divide-gray-100">@foreach ($one['tasks'] as $task)@include('crop_alerts::agenda._task', ['links' => true])@endforeach</ul>
                @elseif ($one['date'] === $today)<p class="text-sm text-gray-600">{{ __('crop_alerts.agenda.nothing') }}</p>@endif
            </li>
        @endforeach
    </ol>
    <p class="mt-4 max-w-3xl text-xs text-gray-500">{{ __('crop_alerts.not_sure') }}</p>
</x-layouts.panel>
