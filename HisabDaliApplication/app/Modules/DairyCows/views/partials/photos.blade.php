{{-- M58.01, M59.01 Up to six pictures of an animal. Needs $cow, $photos, $room and $home (route names of the farm). Taken out of the page of a cow by hand (batch 36). --}}
<section id="photos" class="card mb-4" aria-labelledby="photo-title"><h2 id="photo-title" class="font-semibold">{{ __('dairy_cows.parts.photos') }}</h2>
    @if ($photos->isNotEmpty() || $cow->photo_path)
        <ul class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @if ($cow->photo_path)<li><img src="{{ route('panel.livestock.photo', $cow) }}" alt="{{ __('dairy_cows.photos.alt', ['name' => $cow->asset->name]) }}" loading="lazy" class="aspect-square w-full rounded-lg object-cover"><p class="text-xs text-gray-600">{{ __('dairy_cows.photos.cover') }}</p>
                @allowed('agri.livestock.unit.manage')<form method="POST" action="{{ route($home.'.photos.remove', $cow) }}">@csrf<button class="btn-link !px-0 text-xs text-red-700">{{ __('dairy_cows.photos.remove') }}</button></form>@endallowed</li>@endif
            @foreach ($photos as $p)<li><img src="{{ route($home.'.photos.show', [$cow, $p]) }}" alt="{{ __('dairy_cows.photos.alt', ['name' => $cow->asset->name]) }}" loading="lazy" class="aspect-square w-full rounded-lg object-cover">
                @allowed('agri.livestock.unit.manage')<form method="POST" action="{{ route($home.'.photos.first', [$cow, $p]) }}">@csrf<button class="btn-link !px-0 text-xs">{{ __('dairy_cows.photos.first') }}</button></form><form method="POST" action="{{ route($home.'.photos.remove', $cow) }}">@csrf<input type="hidden" name="photo" value="{{ $p->getKey() }}"><button class="btn-link !px-0 text-xs text-red-700">{{ __('dairy_cows.photos.remove') }}</button></form>@endallowed</li>@endforeach
        </ul>
    @endif
    @php $most = \App\Support\Display::number((int) \App\Modules\DairyCows\Support\DairySettings::get('photos')); @endphp
    @allowed('agri.livestock.unit.manage')
        @if ($room > 0)<form method="POST" action="{{ route($home.'.photos.store', $cow) }}" enctype="multipart/form-data" class="mt-3 max-w-md space-y-2">@csrf
            <label class="label" for="photos-new">{{ __('dairy_cows.photos.add') }}</label><input id="photos-new" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="input"><p class="help">{{ __('dairy_cows.help.photo', ['n' => $most]) }}</p>
            @foreach (['photos', 'photos.0', 'photo'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
            <button class="btn-secondary">{{ __('dairy_cows.photos.add') }}</button></form>
        @else<p class="help mt-2">{{ __('dairy_cows.photos.full', ['n' => $most]) }}</p>@endif
    @endallowed
</section>
