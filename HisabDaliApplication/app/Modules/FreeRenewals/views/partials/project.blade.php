{{-- M47.05 On the page of a project: what has to be renewed for it. Needs $project; include it with the permission service.freelance.renewal.view. Added by hand (batch 29). --}}
@php $rows = \App\Modules\FreeRenewals\Support\Renewals::seen(\App\Support\Access\CurrentBusiness::get())->active()->where('project_id', $project->getKey())->with(['party', 'project'])->orderBy('ends_on')->limit(30)->get(); @endphp
<section class="card mb-4 !px-0" aria-labelledby="renewals_of_project"><h2 id="renewals_of_project" class="px-4 font-semibold">{{ __('free_renewals.title') }}</h2>
    @if ($rows->isEmpty())<p class="mt-1 px-4 text-sm text-gray-600">{{ __('free_renewals.none_here') }}</p>@else @include('free_renewals::partials.rows', ['rows' => $rows, 'client' => false])@endif
    @allowed('service.freelance.renewal.manage')<p class="mt-2 px-4"><a href="{{ route('panel.free_renewals.create', ['project' => $project->getKey()]) }}" class="btn-secondary">+ {{ __('free_renewals.buttons.add') }}</a></p>@endallowed
</section>
