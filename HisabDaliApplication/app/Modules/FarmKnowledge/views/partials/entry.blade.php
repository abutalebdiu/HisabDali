{{--
    M27.03 One checked entry as a farmer reads it. Needs $entry (KnowledgeEntry with crops, photos, treatments) and $dose
    (true: the treatments with their doses). Doses show only while the entry is published and not outdated, whatever $dose says.
    Also used beside a picture of a crop, an expert's answer and a treatment of an animal. Added by hand (batch 25).
--}}
@php
    use App\Modules\FarmKnowledge\Models\KnowledgeEntry; use App\Support\Display;
    $old = $entry->isOutdated() || $entry->state === KnowledgeEntry::REPLACED;
    $signs = $entry->signList();
@endphp
<article class="space-y-4">
    @if ($old)<p class="rounded-lg bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">{{ __('farm_knowledge.old') }}</p>@endif
    @if ($entry->photos->isNotEmpty())
        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            @foreach ($entry->photos as $photo)
                <li><figure>
                    <img src="{{ $photo->url() }}" alt="{{ $photo->caption ?: $entry->name() }}" loading="lazy" width="{{ $photo->width }}" height="{{ $photo->height }}" class="h-36 w-full rounded-lg bg-gray-100 object-cover">
                    <figcaption class="mt-1 text-xs text-gray-600">{{ $photo->caption }}<span class="block">{{ __('farm_knowledge.photo_by', ['name' => $photo->taken_by]) }}@if ($photo->right === 'open' && $photo->right_note) · {{ $photo->right_note }}@endif</span></figcaption>
                </figure></li>
            @endforeach
        </ul>
    @endif

    @if ($signs !== [])
        <section>
            <h3 class="font-semibold">{{ __('farm_knowledge.fields.signs') }}</h3>
            <dl class="mt-1 space-y-2">
                @foreach ($signs as $part => $text)<div><dt class="text-sm text-gray-600">{{ __('farm_knowledge.parts.'.$part) }}</dt><dd class="whitespace-pre-line">{{ $text }}</dd></div>@endforeach
            </dl>
        </section>
    @endif
    @foreach (['looks_like', 'first_steps'] as $field)
        @if (filled($entry->$field))<section><h3 class="font-semibold">{{ __('farm_knowledge.fields.'.$field) }}</h3><p class="mt-1 whitespace-pre-line">{{ $entry->$field }}</p></section>@endif
    @endforeach
    @if (filled($entry->see_somebody))<section class="rounded-lg border border-rose-300 bg-rose-50 px-4 py-3"><h3 class="font-semibold text-rose-900">{{ __('farm_knowledge.fields.see_somebody') }}</h3><p class="mt-1 whitespace-pre-line text-rose-900">{{ $entry->see_somebody }}</p></section>@endif

    @if ($dose && $entry->treatments->isNotEmpty())
        <section>
            <h3 class="font-semibold">{{ __('farm_knowledge.treatments') }}</h3>
            @if (! $entry->mayShowDose())
                <p class="mt-1 text-sm text-gray-700">{{ __('farm_knowledge.dose_hidden') }}</p>
            @else
                <p class="mt-1 text-sm text-gray-700">{{ __('farm_knowledge.treatments_help') }}</p>
                <div class="mt-2 space-y-3">
                    @foreach ($entry->treatments as $treatment)@include('farm_knowledge::partials.treatment', ['treatment' => $treatment, 'entry' => $entry])@endforeach
                </div>
            @endif
        </section>
    @endif

    @if ($entry->months !== [] || filled($entry->weather))
        <section><h3 class="font-semibold">{{ __('farm_knowledge.when') }}</h3>
            @if ($entry->months !== [])<p class="mt-1">{{ collect($entry->months)->map(fn ($m) => __('farm_knowledge.month.'.$m))->join(', ') }}</p>@endif
            @if (filled($entry->weather))<p class="mt-1 whitespace-pre-line">{{ $entry->weather }}</p>@endif
        </section>
    @endif
    @if (filled($entry->prevention))<section><h3 class="font-semibold">{{ __('farm_knowledge.fields.prevention') }}</h3><p class="mt-1 whitespace-pre-line">{{ $entry->prevention }}</p></section>@endif

    <footer class="border-t border-gray-200 pt-3 text-sm text-gray-600">
        @if ($entry->checked_at)<p>{{ __('farm_knowledge.checked_by', ['name' => $entry->checker_name, 'post' => $entry->checker_post, 'date' => Display::date($entry->checked_at->timezone('Asia/Dhaka'))]) }}</p>@endif
        @if ($entry->sources !== [])
            <p class="mt-1">{{ __('farm_knowledge.fields.sources') }}:</p>
            <ul class="list-disc pl-5">
                @foreach ($entry->sources as $source)
                    <li>{{ $source['org'] }}, {{ $source['title'] }}, {{ Display::number($source['year']) }}@if (preg_match('~^https?://~i', (string) ($source['url'] ?? '')))
                        <a href="{{ $source['url'] }}" rel="nofollow noopener noreferrer" target="_blank" class="btn-link !px-0">{{ __('farm_knowledge.source.open') }}</a>@endif</li>
                @endforeach
            </ul>
        @endif
    </footer>
</article>
