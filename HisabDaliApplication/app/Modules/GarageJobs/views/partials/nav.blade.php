{{-- M84 The pages of a garage beside each other. Needs $at (jobs, work, vehicles, works, settings). Added by hand (batch 47). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['jobs' => ['garage_jobs.index', 'job.view'], 'work' => ['garage_work.index', 'work.record'], 'vehicles' => ['garage_vehicles.index', 'vehicle.view'], 'works' => ['garage_works.index', 'job.view'], 'settings' => ['garage_jobs.settings', 'job.manage']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('garage_jobs.nav.label') }}">
    @foreach ($tabs as $key => [$route, $right])
        @if (Access::allows('service.garage.'.$right))<a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('garage_jobs.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
