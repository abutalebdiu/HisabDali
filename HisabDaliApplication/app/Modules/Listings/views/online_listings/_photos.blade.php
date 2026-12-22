{{-- M15.11 Photos of an online product. Needs $onlineListing and $edit (buttons or only the pictures). Added by hand (batch 12). --}}
@php
    use App\Modules\Listings\Support\ListingSettings;
    use App\Support\Display;
    $photos = $onlineListing->photos;
@endphp
<section class="card mt-4" id="photos">
    <h2 class="font-semibold">{{ __('online_listings.photos.title') }}</h2>
    @if ($photos->isEmpty())
        <p class="mt-2 text-sm text-gray-600">{{ __('online_listings.photos.none') }}</p>
    @else
        <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-5">
            @foreach ($photos as $photo)
                <li class="rounded-lg border border-gray-200 p-2">
                    <a href="{{ route('panel.online_listings.photos.show', [$onlineListing, $photo, 'large']) }}" target="_blank" rel="noopener">
                        <img src="{{ route('panel.online_listings.photos.show', [$onlineListing, $photo, 'small']) }}" alt="{{ __('online_listings.photos.alt', ['name' => $onlineListing->title(), 'n' => Display::number($loop->iteration)]) }}" loading="lazy" class="aspect-square w-full rounded object-cover bg-gray-100">
                    </a>
                    <div class="mt-2 flex flex-wrap items-center justify-between gap-1 text-xs">
                        @if ($loop->first)
                            <span class="font-medium text-emerald-700">{{ __('online_listings.photos.main') }}</span>
                        @elseif ($edit)
                            <form method="POST" action="{{ route('panel.online_listings.photos.main', [$onlineListing, $photo]) }}">@csrf @method('PATCH')<button type="submit" class="btn-link !px-0 text-xs">{{ __('online_listings.photos.make_main') }}</button></form>
                        @endif
                        @if ($edit)
                            <form method="POST" action="{{ route('panel.online_listings.photos.destroy', [$onlineListing, $photo]) }}" onsubmit="return confirm(@js(__('online_listings.photos.confirm')))">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-xs !text-red-700">{{ __('online_listings.photos.remove') }}</button></form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($edit && $photos->count() < (int) ListingSettings::get('max_photos'))
        <form method="POST" action="{{ route('panel.online_listings.photos.store', $onlineListing) }}" enctype="multipart/form-data" class="mt-4 border-t border-gray-100 pt-4">
            @csrf
            <label for="photos_input" class="label">{{ __('online_listings.photos.add') }}</label>
            <input type="file" id="photos_input" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="block w-full text-sm">
            <p class="help">{{ __('online_listings.photos.help', ['max' => Display::number(ListingSettings::get('max_photos')), 'mb' => Display::number(intdiv((int) ListingSettings::get('photo_max_kb'), 1024))]) }} {{ __('online_listings.photos.save_first') }}</p>
            @foreach (array_unique([...$errors->get('photos'), ...\Illuminate\Support\Arr::flatten($errors->get('photos.*'))]) as $message)<p class="error">{{ $message }}</p>@endforeach
            <button type="submit" class="btn-secondary mt-3">{{ __('online_listings.photos.add') }}</button>
        </form>
    @endif
</section>
