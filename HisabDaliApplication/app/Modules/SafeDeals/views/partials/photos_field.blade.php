{{-- M80.18 Pictures of a parcel or of what is wrong. Needs $id. Added by hand (batch 48). --}}
@php $mimes = collect((array) App\Modules\ShopChats\Support\ChatSettings::get('photo_mimes'))->map(fn ($m) => '.'.$m)->join(','); @endphp
<div>
    <label for="photos_{{ $id }}" class="label">{{ __('safe_deals.fields.photos') }}</label>
    <input type="file" id="photos_{{ $id }}" name="photos[]" multiple accept="{{ $mimes }}" class="block w-full text-sm">
    <p class="help">{{ __('safe_deals.photos_help', ['max' => App\Support\Display::number((int) App\Modules\SafeDeals\Support\SafeDealSettings::get('photos'))]) }}</p>
    @foreach (['photos', 'photos.0', 'photos.1', 'photos.2', 'photos.3'] as $photoKey)@error($photoKey)<p class="error">{{ $message }}</p>@enderror @endforeach
</div>
