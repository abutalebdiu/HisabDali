{{-- M27.03 Diseases, pests and other harms (/panel/farm_knowledge): own crops first, search by sign or name. Needs $entries, $running, $others, $subject, $crop, $kind, $animal, $search, $any. Added by hand (batch 25). --}}
@php
    use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
    $pill = fn (bool $on) => 'rounded-full px-4 py-2 text-sm ring-1 ring-inset '.($on ? 'bg-emerald-700 text-white ring-emerald-700' : 'bg-white text-gray-800 ring-gray-300 hover:bg-gray-50');
@endphp
<x-layouts.panel :title="__('farm_knowledge.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('farm_knowledge.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('farm_knowledge.intro') }}</p>

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('farm_knowledge.fields.subject') }}">
        @foreach (KnowledgeEntry::SUBJECTS as $s)<a href="{{ route('panel.farm_knowledge.index', ['subject' => $s]) }}" @if ($subject === $s) aria-current="page" @endif class="{{ $pill($subject === $s) }}">{{ __('farm_knowledge.subjects.'.$s) }}</a>@endforeach
    </nav>
    @if ($subject === 'crop' && $running->isNotEmpty())
        <p class="mb-2 text-sm font-medium">{{ __('farm_knowledge.panel.mine') }}</p>
        <div class="mb-4 flex flex-wrap gap-2">@foreach ($running as $c)<a href="{{ route('panel.farm_knowledge.index', array_filter(['crop' => $c->key, 'q' => $search])) }}" @if ($crop?->is($c)) aria-current="true" @endif class="{{ $pill((bool) $crop?->is($c)) }}">{{ $c->label() }}</a>@endforeach</div>
    @endif

    <form method="GET" action="{{ route('panel.farm_knowledge.index') }}" class="card mb-4 grid gap-3 !p-4 sm:grid-cols-4" role="search">
        <input type="hidden" name="subject" value="{{ $subject }}">
        <div class="sm:col-span-2"><label for="q" class="label">{{ __('farm_knowledge.panel.search') }}</label><input type="search" id="q" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ __('farm_knowledge.panel.search_hint') }}" class="input"></div>
        @if ($subject === 'crop')
            <div><label for="crop" class="label">{{ __('farm_knowledge.panel.crop') }}</label><select id="crop" name="crop" class="input"><option value="">{{ __('farm_knowledge.panel.all_crops') }}</option>@foreach ($running->concat($others) as $c)<option value="{{ $c->key }}" @selected($crop?->is($c))>{{ $c->label() }}</option>@endforeach</select></div>
        @elseif ($subject === 'animal')
            <div><label for="animal" class="label">{{ __('farm_knowledge.fields.animal_kinds') }}</label><select id="animal" name="animal" class="input"><option value="">{{ __('farm_knowledge.panel.all_animals') }}</option>@foreach (KnowledgeEntry::ANIMALS as $a)<option value="{{ $a }}" @selected($animal === $a)>{{ __('farm_knowledge.animals.'.$a) }}</option>@endforeach</select></div>
        @endif
        <div><label for="kind" class="label">{{ __('farm_knowledge.fields.kind') }}</label><select id="kind" name="kind" class="input"><option value="">{{ __('farm_knowledge.panel.all_kinds') }}</option>@foreach (KnowledgeEntry::KINDS as $k)<option value="{{ $k }}" @selected($kind === $k)>{{ __('farm_knowledge.kinds.'.$k) }}</option>@endforeach</select></div>
        <div class="sm:col-span-4"><button type="submit" class="btn-primary">{{ __('ui.search') }}</button></div>
    </form>

    @if (! $any)
        <div class="card text-gray-700"><p>{{ __('farm_knowledge.panel.none_yet') }}</p><p class="mt-2 text-sm">{{ __('farm_knowledge.panel.office') }}</p></div>
    @elseif ($entries->isEmpty())
        <div class="card text-gray-700"><p>{{ __('farm_knowledge.panel.none_found') }}</p><p class="mt-2 text-sm">{{ __('farm_knowledge.panel.office') }}</p><p class="mt-2"><a href="{{ route('panel.farm_knowledge.index', ['subject' => $subject]) }}" class="btn-link !px-0">{{ __('farm_knowledge.panel.show_all') }}</a></p></div>
    @else
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($entries as $entry)
                <li><a href="{{ route('panel.farm_knowledge.show', $entry) }}" class="card flex h-full gap-3 !p-4 hover:bg-gray-50">
                    @if ($photo = $entry->photos->first())<img src="{{ $photo->url(small: true) }}" alt="" loading="lazy" width="96" height="96" class="h-24 w-24 flex-none rounded-lg bg-gray-100 object-cover">@endif
                    <span class="min-w-0"><span class="block font-semibold">{{ $entry->name() }}</span><span class="block text-sm text-gray-600">{{ $entry->kindLabel() }} · {{ $entry->forWhat() }}</span>
                        <span class="mt-1 block text-sm">{{ $entry->shortSigns() }}</span>
                        @if ($entry->isOutdated())<span class="mt-1 block text-xs font-medium text-amber-800">{{ __('farm_knowledge.states.outdated') }}</span>@endif
                        <span class="mt-1 block text-sm font-medium text-emerald-700">{{ __('farm_knowledge.panel.open') }}</span></span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $entries->links() }}</div>
    @endif
    @include('farm_knowledge::panel.ask', ['entry' => null, 'crop' => $crop])
</x-layouts.panel>
