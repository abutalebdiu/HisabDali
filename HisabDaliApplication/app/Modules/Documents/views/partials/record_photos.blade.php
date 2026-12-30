{{--
    The photos of an entry on its own page: look, open large, add, remove. Nothing is shown when there is none and none can be added.

        @include('documents::partials.record_photos', ['record' => $activity])
        @include('documents::partials.record_photos', ['record' => $run, 'photoList' => $photos->get($run->id, collect()), 'photoInside' => true])

    record: an Activity, a RecurringBillRun, or a Voucher (one of a recurring bill shows the photos of the bill); photoList: when they were
    read already for a list; photoInside: a small part of a list, no card of its own. Added by hand (batch 50).
--}}
@php
    $photoOf = $record instanceof \App\Models\Voucher ? \App\Modules\Documents\Support\RecordPhotos::ofVoucher($record) : $record;
    $photoType = $photoOf ? (string) \App\Models\Document::ownerTypeOf($photoOf) : '';
    $photoRows = $photoList ?? ($photoOf ? \App\Modules\Documents\Support\RecordPhotos::of($photoOf) : collect());
    // A voucher that was taken back is left as it is, also when its bill waits for a new one.
    $photoAdd = $photoOf && ! ($record instanceof \App\Models\Voucher && ! $record->isPosted()) && \App\Modules\Documents\Support\RecordPhotos::canAdd($photoOf);
    $photoLines = $photoOf ? \App\Modules\Documents\Support\RecordPhotos::costLines($photoOf)->keyBy('id') : collect();
    $photoBag = $photoOf ? $errors->getBag('photos_'.$photoOf->getKey()) : null;
    $photoErrors = $photoBag ? array_unique($photoBag->all()) : [];
    $photoTaken = $photoRows->pluck('voucher_line_id')->filter()->all();
    $photoFree = $photoAdd ? \App\Modules\Documents\Support\RecordPhotos::most($photoType) - $photoRows->whereNull('voucher_line_id')->count() : 0;
    $photoFreeLines = $photoLines->except($photoTaken);
    $photoReason = (array) \App\Modules\Documents\Support\RecordPhotos::get('reason');
@endphp
@if ($photoOf && ($photoRows->isNotEmpty() || $photoAdd))
    <section id="photos-{{ $photoOf->getKey() }}" @class(['print:hidden', 'card mt-4 mb-4' => ! ($photoInside ?? false), 'mt-2' => $photoInside ?? false])>
        @unless ($photoInside ?? false)<h2 class="font-semibold mb-2">{{ __('record_photos.titles.'.$photoType) }}</h2>@endunless
        @foreach ($photoErrors as $photoError)<p class="error mb-2" role="alert">{{ $photoError }}</p>@endforeach
        @if ($photoRows->isNotEmpty())
            <ul class="flex flex-wrap gap-3">
                @foreach ($photoRows as $photo)
                    @php $photoWord = __('record_photos.'.($photo->isPdf() ? 'pdf' : 'n'), ['n' => \App\Support\Display::number($loop->iteration)]); @endphp
                    <li class="w-32 text-xs text-gray-600">
                        <a href="{{ route('panel.record_photos.show', $photo) }}" target="_blank" rel="noopener" title="{{ __('record_photos.open') }}">
                            @if ($photo->isPdf())
                                <span class="flex h-24 w-32 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 font-medium text-emerald-700">{{ $photoWord }}</span>
                            @else
                                <img src="{{ route('panel.record_photos.show', $photo) }}" alt="{{ $photoWord }}" loading="lazy" class="h-24 w-32 rounded-lg border border-gray-200 object-cover">
                            @endif
                        </a>
                        @if ($photo->voucher_line_id && $photoLines->has($photo->voucher_line_id))<span class="mt-1 block">{{ \App\Modules\Documents\Support\RecordPhotos::lineLabel($photoLines->get($photo->voucher_line_id)) }}</span>@endif
                        @if ($photoAdd && \App\Modules\Documents\Support\RecordPhotos::canRemove($photo, $photoOf))
                            <details>
                                <summary class="cursor-pointer py-1 text-red-700">{{ __('record_photos.remove') }}</summary>
                                <form method="POST" action="{{ route('panel.record_photos.destroy', $photo) }}" class="space-y-1">
                                    @csrf
                                    @method('DELETE')
                                    @if (\App\Modules\Documents\Support\RecordPhotos::needsReason($photoOf))
                                        <input type="text" name="photo_reason" class="input !py-1 text-sm" required minlength="{{ $photoReason[0] }}" maxlength="{{ $photoReason[1] }}" placeholder="{{ __('record_photos.reason') }}" aria-label="{{ __('record_photos.reason') }}">
                                    @endif
                                    <button type="submit" class="btn-danger !py-1 text-xs">{{ __('record_photos.remove') }}</button>
                                </form>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        @elseif (! ($photoInside ?? false))
            <p class="text-sm text-gray-500">{{ __('record_photos.none') }}</p>
        @endif
        @if ($photoAdd && ($photoFree > 0 || $photoFreeLines->isNotEmpty()))
            <details class="mt-2" @if ($photoErrors !== []) open @endif>
                <summary class="cursor-pointer text-sm font-medium text-emerald-700">+ {{ __('record_photos.add') }}</summary>
                <form method="POST" action="{{ route('panel.record_photos.store', [$photoType, $photoOf->getKey()]) }}" enctype="multipart/form-data" class="mt-2 max-w-md space-y-2">
                    @csrf
                    @if ($photoLines->isNotEmpty())
                        <label class="block text-sm">{{ __('record_photos.line') }}
                            <select name="line" class="input">
                                @if ($photoFree > 0)<option value="">{{ __('record_photos.whole') }}</option>@endif
                                @foreach ($photoFreeLines as $photoLine)<option value="{{ $photoLine->id }}">{{ \App\Modules\Documents\Support\RecordPhotos::lineLabel($photoLine) }}</option>@endforeach
                            </select>
                        </label>
                    @endif
                    <input type="file" name="photos[]" multiple required accept="image/*{{ \App\Modules\Documents\Support\RecordPhotos::takesPdf($photoType) ? ',application/pdf' : '' }}" class="block w-full text-sm" aria-label="{{ __('record_photos.pick') }}">
                    <p class="help">{{ __('record_photos.help.photo', ['max' => \App\Support\Display::number(\App\Modules\Documents\Support\RecordPhotos::most($photoType))]) }}</p>
                    <button type="submit" class="btn-secondary !py-1.5 text-sm">{{ __('record_photos.save') }}</button>
                </form>
            </details>
        @endif
    </section>
@endif
