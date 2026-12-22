{{-- M80.02 What the poster can do with one ad. Needs $ad. Added by hand (batch 19). --}}
@php use App\Modules\Classifieds\Support\Ads; $button = 'inline-flex h-10 items-center justify-center whitespace-nowrap rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50'; @endphp
<div class="flex flex-wrap gap-2">
    @if ($ad->isDraft())
        <a href="{{ route('ads.edit', $ad) }}" class="{{ $button }}">{{ __('classifieds.mine.open') }}</a>
        <form method="POST" action="{{ route('account.ads.destroy', $ad) }}">@csrf @method('DELETE')<button type="submit" class="{{ $button }} !text-red-700">{{ __('classifieds.mine.delete') }}</button></form>
    @else
        @if (request()->routeIs('account.ads'))<a href="{{ route('account.ads.show', $ad) }}" class="{{ $button }}">{{ __('classifieds.mine.view') }}</a>@endif
        @if (in_array($ad->state, Ads::CHANGEABLE, true))
            <form method="POST" action="{{ route('account.ads.change', $ad) }}">@csrf<button type="submit" class="{{ $button }}">{{ __('classifieds.mine.'.(in_array($ad->state, ['closed', 'expired'], true) ? 'reopen' : 'change')) }}</button></form>
        @endif
        @if (in_array($ad->state, Ads::CLOSABLE, true))
            <form method="POST" action="{{ route('account.ads.close', $ad) }}">@csrf<button type="submit" class="{{ $button }}">{{ __('classifieds.mine.close') }}</button></form>
        @endif
    @endif
</div>
