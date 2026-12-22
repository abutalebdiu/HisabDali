{{-- M80.06 Write a message, or press a ready sentence. Needs $action, $why (ad_chat.errors.* that stops it, or null) and $side (buyer or poster). Added by hand (batch 20). --}}
@php use App\Modules\AdChats\Support\AdChatRules; $most = (array) AdChatRules::get('body'); @endphp
@if ($why !== null)
    <p class="mt-4 rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ __('ad_chat.errors.'.$why) }}</p>
@else
    <form method="POST" action="{{ $action }}" class="mt-5 border-t border-gray-100 pt-4">
        @csrf
        <p class="text-xs font-medium text-gray-500">{{ __('ad_chat.ready_title.'.$side) }}</p>
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach (__('ad_chat.ready.'.$side) as $key => $words)<button type="submit" name="ready" value="{{ $key }}" class="rounded-full border border-violet-200 bg-violet-50 px-3 py-1.5 text-sm text-violet-800 hover:bg-violet-100">{{ $words }}</button>@endforeach
        </div>
    </form>
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="mt-4 space-y-3" novalidate>
        @csrf
        <x-form.textarea name="body" :label="__('ad_chat.message')" :maxlength="$most[1]" />
        <div>
            <label for="photos" class="label">{{ __('ad_chat.photos') }}</label>
            <input type="file" id="photos" name="photos[]" multiple accept="{{ collect((array) AdChatRules::get('photo_mimes'))->map(fn ($m) => '.'.$m)->join(',') }}" class="block w-full text-sm">
            <p class="help">{{ __('ad_chat.photos_help', ['max' => App\Support\Display::number((int) AdChatRules::get('photos'))]) }}</p>
            @foreach (['photos', 'photos.0', 'photos.1', 'photos.2'] as $key)@error($key)<p class="error">{{ $message }}</p>@enderror @endforeach
        </div>
        <button type="submit" class="btn-primary h-11 px-6">{{ __('ad_chat.send') }}</button>
    </form>
@endif
