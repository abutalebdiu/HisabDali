{{-- M80.05 Keep an ad for later, or take it off again. Needs $ad; $class for the form. Not on one's own ad. Signed out it leads through the log-in page and back. Added by hand (batch 20). --}}
@php $saver = auth('web')->user(); $isSaved = App\Modules\AdChats\Support\SavedAds::has($saver, $ad); @endphp
@if ($saver === null || (string) $saver->getKey() !== (string) $ad->user_id)
    <form method="POST" action="{{ route('ads.keep', $ad->getKey()) }}" class="{{ $class ?? '' }}">
        @csrf
        <button type="submit" @class(['inline-flex items-center gap-1 text-sm hover:text-rose-600', 'font-medium text-rose-600' => $isSaved, 'text-gray-600' => ! $isSaved]) aria-pressed="{{ $isSaved ? 'true' : 'false' }}">@include('site.partials.icon', ['name' => 'heart', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.'.($isSaved ? 'saved' : 'save')) }}</button>
        @error('save')<p class="error">{{ $message }}</p>@enderror
    </form>
@endif
