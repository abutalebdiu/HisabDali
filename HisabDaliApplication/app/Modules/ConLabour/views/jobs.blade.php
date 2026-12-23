{{-- M45.03 Fixed price work of gangs (/panel/con_labour/jobs). Needs $jobs, $figures, $state, $project, $projects. Added by hand (batch 28). --}}
<x-layouts.panel :title="__('con_labour.jobs.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_labour.jobs.title') }}</h1><p class="mt-1 text-sm text-gray-600">{{ __('con_labour.jobs.intro') }}</p></div>
        @if ($projects !== [])@allowed('service.contractor.labour.manage')<a href="{{ route('panel.con_labour.job.create', array_filter(['project' => $project?->getKey()])) }}" class="btn-primary">+ {{ __('con_labour.buttons.job') }}</a>@endallowed @endif
    </div>
    @include('con_labour::partials.nav', ['at' => 'jobs'])
    <form method="GET" action="{{ route('panel.con_labour.jobs') }}" class="mb-3 flex flex-wrap gap-2">
        <select name="project" class="input !w-auto max-w-full" aria-label="{{ __('con_labour.fields.project_id') }}"><option value="">{{ __('con_labour.every_site') }}</option>@foreach ($projects as $id => $name)<option value="{{ $id }}" @selected((string) $project?->getKey() === (string) $id)>{{ $name }}</option>@endforeach</select>
        <select name="state" class="input !w-auto" aria-label="{{ __('con_labour.fields.to') }}">@foreach (__('con_labour.job_states') as $key => $words)<option value="{{ $key }}" @selected($state === $key)>{{ $words }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('con_labour.buttons.show') }}</button>
    </form>
    @if ($jobs->isEmpty())<p class="card text-gray-600">{{ __('con_labour.jobs.none') }}</p>
    @else<ul class="card max-w-3xl divide-y divide-gray-100 !py-0">@foreach ($jobs as $job)@include('con_labour::partials.job_item', ['job' => $job, 'f' => $figures[(string) $job->getKey()], 'who' => true])@endforeach</ul><div class="mt-4">{{ $jobs->links() }}</div>@endif
</x-layouts.panel>
