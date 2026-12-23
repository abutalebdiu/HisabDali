{{-- M45.04 All papers of materials (/panel/con_materials/papers?kind=&project=). Needs $papers, $kind, $project, $options. Added by hand (batch 28). --}}
@php use App\Modules\ConMaterials\Models\ConMaterialPaper; @endphp
<x-layouts.panel :title="__('con_materials.papers.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_materials.title') }}</h1>
    @include('con_materials::partials.nav', ['at' => 'papers'])
    <form method="GET" action="{{ route('panel.con_materials.papers.index') }}" class="mb-3 flex flex-wrap items-end gap-2">
        <select name="project" class="input max-w-xs" aria-label="{{ __('con_materials.fields.project_id') }}"><option value="">{{ __('con_materials.papers.all_sites') }}</option>@foreach ($options as $id => $name)<option value="{{ $id }}" @selected($project === $id)>{{ $name }}</option>@endforeach</select>
        <select name="kind" class="input max-w-xs" aria-label="{{ __('con_materials.papers.all_kinds') }}"><option value="">{{ __('con_materials.papers.all_kinds') }}</option>@foreach (ConMaterialPaper::KINDS as $one)<option value="{{ $one }}" @selected($kind === $one)>{{ __('con_materials.kinds.'.$one) }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('con_materials.papers.show') }}</button>
    </form>
    @if ($papers->isEmpty())<p class="card text-gray-600">{{ __('con_materials.papers.none') }}</p>
    @else
        @include('con_materials::partials.paper_rows')
        <div class="mt-4">{{ $papers->links() }}</div>
    @endif
</x-layouts.panel>
