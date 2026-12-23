{{-- M80.15 In a talk about an ad, for the one who asked: give an opinion about the poster, or see one's own. Needs $chat, $viewer. Added by hand (batch 24). --}}
@if ($viewer === App\Modules\AdChats\Models\AdChat::BUYER)
    @php $given = App\Modules\AdRatings\Support\AdRatings::ofChat($chat); $mayRate = $given === null && App\Modules\AdRatings\Support\AdRatingRight::why($chat, auth()->user()) === null; @endphp
    @if ($given || $mayRate)
        <p class="flex flex-wrap items-center gap-2 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm">
            <span class="min-w-0 flex-1 text-gray-800">{{ __('ad_rating.'.($given ? 'you_wrote' : 'how_was_it')) }}</span>
            <a href="{{ route('account.ad_ratings.write', $chat) }}" class="btn-secondary h-10">{{ __('ad_rating.'.($given ? 'see_mine' : 'give')) }}</a>
        </p>
    @endif
@endif
