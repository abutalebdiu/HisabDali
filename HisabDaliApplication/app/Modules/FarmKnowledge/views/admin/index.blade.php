{{-- M27.03 Entries for the admin (/admin/farm_knowledge). Needs $entries, $counts, $tab, $filters, $crops. Added by hand (batch 25). --}}
@php
    use App\Modules\FarmKnowledge\Models\KnowledgeEntry; use App\Support\Access\Access; use App\Support\Display;
    $keep = array_filter(['q' => $filters['q'], 'subject' => $filters['subject'], 'kind' => $filters['kind'], 'crop' => $filters['crop']?->key]);
@endphp
<x-layouts.admin :title="__('farm_knowledge.admin.title')">
    @include('farm_knowledge::admin.nav', ['active' => 'list'])
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold">{{ __('farm_knowledge.admin.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('farm_knowledge.admin.intro') }}</p></div>
        @if (Access::allows('admin.farm_knowledge.update'))<a href="{{ route('admin.farm_knowledge.create') }}" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('farm_knowledge.admin.new') }}</a>@endif
    </div>
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('farm_knowledge.admin.nav_list') }}">
        @foreach ($counts as $key => $n)
            <a href="{{ route('admin.farm_knowledge.index', ['state' => $key] + $keep) }}" @if ($tab === $key) aria-current="page" @endif
               @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $tab !== $key])>{{ __('farm_knowledge.states.'.$key) }} ({{ Display::number($n) }})</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('admin.farm_knowledge.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="state" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-xs" aria-label="{{ __('ui.search') }}">
        <select name="subject" class="input max-w-44" aria-label="{{ __('farm_knowledge.fields.subject') }}"><option value="">{{ __('farm_knowledge.admin.all_subjects') }}</option>@foreach (KnowledgeEntry::SUBJECTS as $s)<option value="{{ $s }}" @selected($filters['subject'] === $s)>{{ __('farm_knowledge.subjects.'.$s) }}</option>@endforeach</select>
        <select name="kind" class="input max-w-44" aria-label="{{ __('farm_knowledge.fields.kind') }}"><option value="">{{ __('farm_knowledge.panel.all_kinds') }}</option>@foreach (KnowledgeEntry::KINDS as $k)<option value="{{ $k }}" @selected($filters['kind'] === $k)>{{ __('farm_knowledge.kinds.'.$k) }}</option>@endforeach</select>
        <select name="crop" class="input max-w-44" aria-label="{{ __('farm_knowledge.fields.crops') }}"><option value="">{{ __('farm_knowledge.panel.all_crops') }}</option>@foreach ($crops as $c)<option value="{{ $c->key }}" @selected($filters['crop']?->is($c))>{{ $c->label() }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($entries->isEmpty())
        <p class="card text-gray-600">{{ __('farm_knowledge.admin.empty') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($entries as $entry)
                <li class="card flex gap-3 !p-4">
                    @if ($photo = $entry->photos->first())<img src="{{ $photo->url(small: true) }}" alt="" loading="lazy" class="h-16 w-16 flex-none rounded-lg bg-gray-100 object-cover">@endif
                    <div class="min-w-0">
                        <a href="{{ route('admin.farm_knowledge.show', $entry) }}" class="font-semibold hover:underline">{{ $entry->name() }}</a> @include('farm_knowledge::admin.state', ['state' => $entry->stateNow()])
                        <p class="text-sm text-gray-600">{{ $entry->kindLabel() }} · {{ $entry->forWhat() }} · {{ __('farm_knowledge.admin.version', ['version' => Display::number($entry->version)]) }}</p>
                        <p class="text-xs text-gray-600">{{ __('farm_knowledge.admin.written_by', ['name' => $entry->creator?->name]) }}@if ($entry->isShown() && $entry->check_again_on) · {{ __('farm_knowledge.admin.check_on', ['date' => Display::date($entry->check_again_on)]) }}@endif</p>
                        @if ($entry->open_reports > 0)<p class="text-xs font-medium text-rose-700">{{ __('farm_knowledge.admin.open_reports', ['count' => Display::number($entry->open_reports)]) }}</p>@endif
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $entries->links() }}</div>
    @endif
</x-layouts.admin>
