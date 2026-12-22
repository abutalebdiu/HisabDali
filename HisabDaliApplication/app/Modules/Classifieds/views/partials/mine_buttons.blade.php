{{-- M80.02, M80.09 What the poster can do with one ad; in the list (account.ads) and on its own page. Needs $ad. Added by hand (batch 19, 20). --}}
@php
    use App\Modules\AdBoosts\Support\AdLife; use App\Modules\AdBoosts\Support\AdPrices; use App\Modules\Classifieds\Support\Ads; use App\Modules\Classifieds\Support\AdSettings; use App\Support\Display;
    $button = 'inline-flex h-10 items-center justify-center whitespace-nowrap rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50';
    $inList = request()->routeIs('account.ads'); $over = in_array($ad->state, AdLife::AGAIN, true); $live = $ad->isLive() && $ad->held_at === null;
    $next = $live && AdSettings::get('renew_on') ? AdLife::nextRenewal($ad) : null;
@endphp
<div class="flex flex-wrap gap-2">
    @if ($ad->isDraft())
        <a href="{{ route('ads.edit', $ad) }}" class="{{ $button }}">{{ __('classifieds.mine.open') }}</a>
        <form method="POST" action="{{ route('account.ads.destroy', $ad) }}">@csrf @method('DELETE')<button type="submit" class="{{ $button }} !text-red-700">{{ __('classifieds.mine.delete') }}</button></form>
    @else
        @if ($inList)<a href="{{ route('account.ads.show', $ad) }}" class="{{ $button }}">{{ __('classifieds.mine.view') }}</a>@endif
        @if ($over)<form method="POST" action="{{ route('account.ads.again', $ad) }}">@csrf<button type="submit" class="{{ $button }} !border-emerald-600 !text-emerald-700">{{ __('ad_boosts.mine.again') }}</button></form>@endif
        @if ($next !== null && ! $next->isFuture() && ! $ad->low_until?->isFuture())
            <form method="POST" action="{{ route('account.ads.renew', $ad) }}">@csrf<button type="submit" class="{{ $button }} !border-emerald-600 !text-emerald-700">{{ __('ad_boosts.mine.renew') }}</button></form>
        @endif
        @if (($live || $ad->state === 'review') && AdPrices::selling())<a href="{{ route('account.ads.boost', $ad) }}" class="{{ $button }}">{{ __('ad_boosts.mine.boost') }}</a>@endif
        @if ($inList && in_array($ad->state, AdLife::SELLABLE, true))<a href="{{ route('account.ads.show', $ad) }}#sold" class="{{ $button }}">{{ __('ad_boosts.mine.sold') }}</a>@endif
        @if ($over || in_array($ad->state, Ads::CHANGEABLE, true))
            <form method="POST" action="{{ route('account.ads.change', $ad) }}">@csrf<button type="submit" class="{{ $button }}">{{ __($over ? 'ad_boosts.mine.edit_first' : 'classifieds.mine.change') }}</button></form>
        @endif
        @if (in_array($ad->state, Ads::CLOSABLE, true))
            <form method="POST" action="{{ route('account.ads.close', $ad) }}">@csrf<button type="submit" class="{{ $button }}">{{ __('classifieds.mine.close') }}</button></form>
        @endif
    @endif
</div>
@if (! $inList && $next?->isFuture())<p class="mt-2 text-xs text-gray-500">{{ __('ad_boosts.mine.renew_from', ['date' => Display::date($next->copy()->timezone('Asia/Dhaka'))]) }}</p>@endif
