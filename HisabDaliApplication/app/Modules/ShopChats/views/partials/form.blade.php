{{-- M20.04 Write a message. Needs $action (address) and $why (shop_chat.errors.* that stops it, or null); $hidden = fields sent along. Added by hand (batch 17). --}}
@php use App\Modules\ShopChats\Support\ChatSettings; [$least, $most] = (array) ChatSettings::get('body'); @endphp
@if ($why !== null)
    <p class="mt-4 rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ __('shop_chat.errors.'.$why) }}</p>
@else
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="mt-5 space-y-3 border-t border-gray-100 pt-5" novalidate>
        @csrf
        @foreach ($hidden ?? [] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <x-form.textarea name="body" :label="__('shop_chat.message')" :maxlength="$most" />
        <div>
            <label for="photos" class="label">{{ __('shop_chat.photos') }}</label>
            <input type="file" id="photos" name="photos[]" multiple accept="{{ collect((array) ChatSettings::get('photo_mimes'))->map(fn ($m) => '.'.$m)->join(',') }}" class="block w-full text-sm">
            <p class="help">{{ __('shop_chat.photos_help', ['max' => App\Support\Display::number((int) ChatSettings::get('photos'))]) }}</p>
            @foreach (['photos', 'photos.0', 'photos.1', 'photos.2'] as $key)@error($key)<p class="error">{{ $message }}</p>@enderror @endforeach
        </div>
        <button type="submit" class="btn-primary">{{ __('shop_chat.send') }}</button>
        <p class="text-xs text-gray-500">{{ __('shop_chat.safe') }}</p>
    </form>
@endif
