{{-- M68.05 The tabs of a decorator's things and their hires. $at: hires, new, gears, report. Added by hand (batch 41). --}}
@php
    use App\Support\Access\Access;
    $links = ['hires' => ['panel.gear_hires.index', 'service.events.hire.view'], 'new' => ['panel.gear_hires.create', 'service.events.hire.record'], 'gears' => ['panel.event_gears.index', 'service.events.gear.view'], 'report' => ['panel.gear_hires.report', 'service.events.hire.view']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('gear_hires.title') }}">
    @foreach ($links as $key => [$route, $may])
        @if (Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('gear_hires.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
