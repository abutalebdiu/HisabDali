{{--
    M27.01 What came of one look (/panel/crop_photos/{id}). On top always: a first idea, not certain. Each guess stands beside the checked
    entry, without its doses; these are shown only after the farmer said that the signs match, and only out of the entry.
    Needs $look, $state, $entries (by key), $noAi (reason or null), $sample. Added by hand (batch 25).
--}}
@php use App\Support\Display; $ways = ['crop' => $look->crop, 'lookId' => (string) $look->getKey()]; $compare = array_values(array_filter($look->toCompare(), fn ($g) => isset($entries[$g['key']]))); $unsure = array_values(array_filter($look->unsure(), fn ($g) => isset($entries[$g['key']]))); $matched = $look->outcome === 'matched' ? ($entries[$look->matched_key] ?? null) : null; @endphp
<x-layouts.panel :title="__('crop_photos.result')">
    <a href="{{ route('panel.crop_photos.index') }}" class="btn-link !px-0">← {{ __('crop_photos.title') }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $look->crop?->label() }}, {{ __('crop_photos.parts.'.$look->plant_part) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ Display::date($look->created_at->copy()->timezone('Asia/Dhaka')) }}@if ($look->operation) · {{ $look->operation->title }}@endif @if ($look->began_days !== null) · {{ __('crop_photos.began', ['days' => Display::number($look->began_days)]) }}@endif</p>

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach ($look->files as $file)
            <a href="{{ route('panel.crop_photos.picture', [$look, $file->page]) }}" target="_blank" rel="noopener"><img src="{{ route('panel.crop_photos.picture', [$look, $file->page]) }}" alt="{{ __('crop_photos.picture', ['no' => Display::number($file->page)]) }}" class="h-36 rounded-lg border border-gray-200 object-cover"></a>
        @endforeach
    </div>
    @if ($look->words)<p class="mb-4 max-w-2xl break-words text-sm text-gray-700">“{{ $look->words }}”</p>@endif

    @if ($state === 'waiting')
        <div class="card max-w-2xl space-y-3"><p role="status">{{ __('crop_photos.waiting') }}</p><a href="{{ route('panel.crop_photos.show', $look) }}" class="btn-secondary">{{ __('crop_photos.look_again') }}</a></div>
    @elseif ($state === 'no_ai')
        @include('crop_photos::partials.no_ai', ['why' => $look->ai_error ?? $noAi])
        @if ($noAi === null)
            <form method="POST" action="{{ route('panel.crop_photos.ask', $look) }}" class="card mb-4 max-w-2xl space-y-3" novalidate>
                @csrf
                <h2 class="font-semibold">{{ __('crop_photos.show_ai') }}</h2>
                @include('crop_photos::partials.notice')
                <button type="submit" class="btn-secondary">{{ __('crop_photos.look') }}</button>
            </form>
        @endif
        <section class="card max-w-2xl space-y-3"><p>{{ __('crop_photos.compare_yourself') }}</p>@include('crop_photos::partials.ways', $ways)</section>
    @else
        <div class="mb-4 max-w-3xl rounded-xl border-2 border-amber-400 bg-amber-50 p-4 text-amber-950" role="note">
            <p class="text-lg font-bold">{{ __('crop_photos.not_sure_title') }}</p>
            <p class="text-sm">{{ __('crop_photos.not_sure_text') }}</p>
            @if ($sample)<p class="mt-1 text-sm font-semibold">{{ __('crop_photos.sample') }}</p>@endif
        </div>

        @if ($look->outcome === 'matched')
            <section class="max-w-3xl space-y-3">
                <p class="font-medium">{{ __('crop_photos.you_matched') }}</p>
                @if ($matched)
                    <div class="card"><h2 class="mb-3 text-lg font-semibold">{{ $matched->name() }}</h2>@include('farm_knowledge::partials.entry', ['entry' => $matched, 'dose' => true])</div>
                @else
                    <p class="card text-amber-900">{{ __('crop_photos.entry_gone') }}</p>
                @endif
                <p class="text-sm text-gray-700">{{ __('crop_photos.still_unsure') }}</p>
                @include('crop_photos::partials.ways', $ways)
            </section>
        @elseif ($look->outcome === 'no_match' || $compare === [])
            <section class="card max-w-2xl space-y-3">
                <p>{{ __('crop_photos.'.($look->outcome === 'no_match' ? 'none_matched' : ($state === 'bad_picture' ? 'bad_picture' : ($state === 'none' ? 'nothing_known' : 'too_unsure')))) }}</p>
                @if ($state === 'bad_picture')<a href="{{ route('panel.crop_photos.create', array_filter(['cycle' => $look->operation_id, 'crop' => $look->crop?->key])) }}" class="btn-secondary">{{ __('crop_photos.new_picture') }}</a>@endif
                @include('crop_photos::partials.ways', $ways)
                @if ($look->outcome === null && $unsure !== [])
                    <div class="text-sm text-gray-700">
                        <p>{{ __('crop_photos.unsure_list') }}</p>
                        <ul class="mt-1 list-disc pl-5">
                            @foreach ($unsure as $guess)<li>@allowed('agri.advice.knowledge.view')<a href="{{ route('panel.farm_knowledge.show', $entries[$guess['key']]) }}" class="btn-link !px-0">{{ $entries[$guess['key']]->name() }}</a>@else{{ $entries[$guess['key']]->name() }}@endallowed</li>@endforeach
                        </ul>
                    </div>
                @endif
            </section>
        @else
            <h2 class="mb-2 text-lg font-semibold">{{ __('crop_photos.which') }}</h2>
            <p class="mb-3 max-w-3xl text-sm text-gray-700">{{ __('crop_photos.which_help') }}</p>
            <ol class="max-w-3xl space-y-4">
                @foreach ($compare as $guess)
                    <li class="card space-y-3">
                        <h3 class="text-lg font-semibold">{{ $entries[$guess['key']]->name() }}</h3>
                        <p class="text-sm"><span class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-900">{{ __('crop_photos.sure.'.$guess['sure']) }}</span>@if ($guess['seen'] !== '') {{ __('crop_photos.seen', ['words' => $guess['seen']]) }}@endif</p>
                        @include('farm_knowledge::partials.entry', ['entry' => $entries[$guess['key']], 'dose' => false])
                        <form method="POST" action="{{ route('panel.crop_photos.answer', $look) }}">@csrf<input type="hidden" name="key" value="{{ $guess['key'] }}"><button type="submit" class="btn-primary">{{ __('crop_photos.it_matches') }}</button></form>
                    </li>
                @endforeach
            </ol>
            <form method="POST" action="{{ route('panel.crop_photos.answer', $look) }}" class="mt-4">@csrf<input type="hidden" name="key" value="none"><button type="submit" class="btn-secondary">{{ __('crop_photos.none_match') }}</button></form>
            <div class="mt-4 max-w-3xl space-y-2"><p class="text-sm text-gray-700">{{ __('crop_photos.still_unsure') }}</p>@include('crop_photos::partials.ways', $ways)</div>
        @endif
        @if ($look->outcome !== null && $look->guesses !== [])
            <form method="POST" action="{{ route('panel.crop_photos.answer', $look) }}" class="mt-3">@csrf<input type="hidden" name="key" value="again"><button type="submit" class="btn-link !px-0">{{ __('crop_photos.compare_again') }}</button></form>
        @endif
    @endif

    <details class="mt-6 text-sm">
        <summary class="cursor-pointer text-red-700">{{ __('crop_photos.delete') }}</summary>
        <form method="POST" action="{{ route('panel.crop_photos.destroy', $look) }}" class="mt-2 space-y-2">@csrf @method('DELETE')<p>{{ __('crop_photos.delete_help') }}</p><button type="submit" class="btn-secondary text-red-700">{{ __('crop_photos.delete') }}</button></form>
    </details>
</x-layouts.panel>
