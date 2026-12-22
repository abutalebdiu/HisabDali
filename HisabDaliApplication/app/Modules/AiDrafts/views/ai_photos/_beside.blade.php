{{-- M36.03 beside the draft card: the pages (a tap opens one large), what was read from them (names and numbers of
     people hidden) and reading them again as another kind of paper. $draft, $photos, $papers. Added by hand (batch 11). --}}
<aside class="card mb-4 space-y-3 lg:sticky lg:top-4">
    <p class="text-sm font-medium">{{ __('ai_photos.papers.'.($draft->paper_kind ?? 'unsure')) }}</p>

    @forelse ($photos as $photo)
        <a href="{{ route('panel.ai_photos.photo', $photo) }}" target="_blank" rel="noopener" class="block">
            <img src="{{ route('panel.ai_photos.photo', $photo) }}" alt="{{ __('ai_photos.page', ['n' => \App\Support\Display::number($photo->page)]) }}"
                 width="{{ $photo->width }}" height="{{ $photo->height }}" loading="lazy" class="h-auto w-full rounded-lg border border-gray-200">
        </a>
    @empty
        <p class="text-sm text-gray-600">{{ __('ai_photos.photo_deleted') }}</p>
    @endforelse

    @if ($draft->input_text_masked)
        <details class="text-sm">
            <summary class="cursor-pointer text-gray-600">{{ __('ai_photos.what_was_read') }}</summary>
            <p class="mt-2 whitespace-pre-line text-gray-700">{{ $draft->input_text_masked }}</p>
        </details>
    @endif

    @if ($photos->isNotEmpty() && $papers !== [])
        <form method="POST" action="{{ route('panel.ai_photos.again', $draft) }}" class="space-y-2 border-t pt-3">
            @csrf
            <x-form.select name="paper" :label="__('ai_photos.read_as')" :value="$draft->paper_kind"
                :options="collect($papers)->mapWithKeys(fn ($p) => [$p => __('ai_photos.papers.'.$p)])->all()" />
            <button type="submit" class="btn-secondary">{{ __('ai_photos.read_again') }}</button>
            <p class="help">{{ __('ai_photos.read_again_help') }}</p>
        </form>
    @endif
</aside>
