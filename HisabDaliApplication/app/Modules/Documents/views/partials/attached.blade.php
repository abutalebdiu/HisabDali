{{--
    M34.01 Papers and photos of one record, for any module's show page:

        @include('documents::partials.attached', ['owner' => $asset])
        @include('documents::partials.attached', ['owner' => $plot, 'only' => 'photos'])
        @include('documents::partials.attached', ['owner' => $party, 'only' => 'papers'])

    owner: a Business, Asset, Party or Membership of the open business.
    only:  'photos', 'papers' or null for both (default).
    Shows nothing when the person may not see this record's papers.
    Photos are shown small from the private file route (no thumbnails are
    made; the browser scales them). Removing goes to the removed list
    for 30 days (FR-M34.01-07). Batch 11: a renewed paper is not listed (it
    is on the new one's page); further pages are counted on their first page.
    Added by hand (not from the generator).
--}}
@php
    use App\Models\Document;
    use App\Support\Display;
    use App\Modules\Documents\Support\DocumentOwners;

    $only = $only ?? null;
    $canSee = isset($owner) && $owner && Document::ownerTypeOf($owner) !== null && DocumentOwners::canView($owner);
    if ($canSee) {
        $holds = \App\Support\Access\Access::allows(...);
        $all = \App\Modules\Documents\Support\IdentityDocs::limit(\App\Modules\RentTerms\Support\Deeds::limit(Document::forOwner($owner), $holds), $holds)->current()->latest()->get();
        $photos = $all->where('kind', Document::PHOTO)->values();
        $papers = $all->where('kind', '!=', Document::PHOTO)->whereNull('page_of_id')->values();
        $pageCounts = $all->whereNotNull('page_of_id')->countBy('page_of_id');
        $ownerKey = Document::ownerTypeOf($owner).':'.$owner->getKey();
        $back = '/'.ltrim(request()->path(), '/');
        $open = DocumentOwners::acceptsNew($owner) && DocumentOwners::canChange($owner);
        $maxPhotos = (int) config('hisabdali.documents.max_photos');
        $land = $owner instanceof \App\Models\Business || ($owner instanceof \App\Models\Asset && $owner->isLand()); // a farm or a plot: its boundary is worth a picture
    }
@endphp

@if ($canSee)
    @if ($only !== 'papers')
        <section class="card" aria-labelledby="photos-{{ $owner->getKey() }}">
            <div class="flex items-center justify-between gap-2">
                <h2 id="photos-{{ $owner->getKey() }}" class="font-semibold">{{ __('documents.photos') }} <span class="text-sm font-normal text-gray-500">{{ Display::number($photos->count()) }}/{{ Display::number($maxPhotos) }}</span></h2>
                @allowed('core.document.document.create')
                    @if ($open && $photos->count() < $maxPhotos)
                        <a href="{{ route('panel.documents.create', ['owner' => $ownerKey, 'kind' => Document::PHOTO, 'back' => $back]) }}" class="btn-secondary !py-1.5 text-sm">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('documents.add_photo') }}</a>
                    @endif
                @endallowed
            </div>
            @if ($photos->isEmpty())
                <p class="text-sm text-gray-500 mt-2">{{ __($land ? 'documents.no_photos_land' : 'documents.no_photos') }}</p>
            @else
                <ul class="mt-3 grid grid-cols-3 sm:grid-cols-5 gap-2">
                    @foreach ($photos as $photo)
                        <li>
                            <a href="{{ route('panel.documents.show', $photo) }}" class="block aspect-square overflow-hidden rounded-xl bg-gray-100" title="{{ $photo->displayTitle() }}">
                                {{-- A sealed photo (M44.02) opens on its own page only, where each look is written down. --}}
                                @if ($photo->isImage() && ! $photo->sealed)
                                    <img src="{{ route('panel.documents.file', $photo) }}" alt="{{ $photo->displayTitle() }}" class="h-full w-full object-cover" loading="lazy">
                                @else
                                    <span class="h-full w-full grid place-items-center text-gray-500">@include('site.partials.icon', ['name' => 'doc', 'class' => 'h-6 w-6'])</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if ($only !== 'photos')
        <section class="card" aria-labelledby="papers-{{ $owner->getKey() }}">
            <div class="flex items-center justify-between gap-2">
                <h2 id="papers-{{ $owner->getKey() }}" class="font-semibold">{{ __('documents.papers') }} <span class="text-sm font-normal text-gray-500">{{ Display::number($papers->count()) }}</span></h2>
                @allowed('core.document.document.create')
                    @if ($open)
                        <a href="{{ route('panel.documents.create', ['owner' => $ownerKey, 'back' => $back]) }}" class="btn-secondary !py-1.5 text-sm">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('documents.add_paper') }}</a>
                    @endif
                @endallowed
            </div>
            @unless (DocumentOwners::acceptsNew($owner))
                <p class="help">{{ __('documents.owner_archived', ['owner' => DocumentOwners::kindLabel($owner)]) }}</p>
            @endunless
            @if ($papers->isEmpty())
                <p class="text-sm text-gray-500 mt-2">{{ __('documents.no_papers') }}</p>
            @else
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($papers as $paper)
                        <li class="py-2.5 flex items-center gap-3">
                            <span class="h-9 w-9 shrink-0 rounded-lg bg-emerald-50 text-emerald-700 grid place-items-center">@include('site.partials.icon', ['name' => 'doc', 'class' => 'h-4 w-4'])</span>
                            <a href="{{ route('panel.documents.show', $paper) }}" class="min-w-0 flex-1">
                                <span class="block font-medium truncate">{{ $paper->displayTitle() }}</span>
                                <span class="block text-xs text-gray-500 truncate">{{ Document::kindLabel($paper->kind) }}@if ($paper->number) · {{ Display::code($paper->number) }}@endif · {{ ($pageCounts[(string) $paper->getKey()] ?? 0) ? __('documents.pages').': '.Display::number((string) ($pageCounts[(string) $paper->getKey()] + 1)) : ($paper->file_path === '' ? __('documents.no_file') : $paper->sizeText()) }}</span>
                                @include('documents::partials.end_date', ['document' => $paper])
                            </a>
                            @if ($paper->file_path !== '' && ! $paper->sealed)<a href="{{ route('panel.documents.file', ['document' => $paper, 'download' => 1]) }}" class="btn-link !px-2" aria-label="{{ __('documents.download') }}">@include('site.partials.icon', ['name' => 'download', 'class' => 'h-4 w-4'])</a>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
@endif
