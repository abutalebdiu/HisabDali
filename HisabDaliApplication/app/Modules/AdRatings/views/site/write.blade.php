{{-- M80.15 The opinion about the poster of the ad of one talk (/account/ad_ratings/about/{chat}). Needs $chat, $rating (or null), $why (or null), $open. Added by hand (batch 24). --}}
@php use App\Modules\AdChats\Models\AdChat; use App\Modules\AdRatings\Models\AdRating; use App\Modules\AdRatings\Support\AdRatings; use App\Modules\Classifieds\Support\AdSettings; use App\Support\Display; $name = $chat->nameOf(AdChat::POSTER); $days = Display::number((int) AdSettings::get('rating_edit_days')); $said = $rating?->answers() ?? []; @endphp
<x-layouts.site :title="__('ad_rating.write.title', ['name' => $name])">
    @include('site.partials.page-head', ['heading' => __('ad_rating.write.title', ['name' => $name]), 'intro' => $chat->subject, 'parent' => [__('ad_rating.mine.title'), route('account.ad_ratings.index')]])
    <section class="mx-auto max-w-2xl space-y-5 px-4 py-8">
        @error('rating')<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
        @if ($why !== null)
            <p class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-700 shadow-sm">{{ $why }}</p>
        @elseif (! $open)
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">@include('ad_ratings::partials.item', ['all' => true])</div>
        @else
            <form method="POST" action="{{ route('account.ad_ratings.save', $chat) }}" class="space-y-5 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm" novalidate>
                @csrf
                @include('shop_reviews::partials.choose', ['name' => 'stars', 'id' => 'stars', 'label' => __('ad_rating.fields.stars'), 'value' => $rating?->stars, 'keep' => true])
                <div class="space-y-3">
                    <p class="label">{{ __('ad_rating.write.questions') }}</p>
                    @foreach (AdRating::WORDS as $word)
                        @php $now = old('words.'.$word, isset($said[$word]) ? ($said[$word] ? 'yes' : 'no') : ''); @endphp
                        <fieldset class="flex flex-wrap items-center gap-2 rounded-xl bg-gray-50 px-3 py-2">
                            <legend class="sr-only">{{ __('ad_rating.words.'.$word.'.ask') }}</legend>
                            <span class="min-w-0 flex-1 text-sm text-gray-800" aria-hidden="true">{{ __('ad_rating.words.'.$word.'.ask') }}</span>
                            @foreach (['yes', 'no'] as $side)
                                <label class="flex h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 text-sm has-[:checked]:border-violet-500 has-[:checked]:bg-violet-50"><input type="radio" name="words[{{ $word }}]" value="{{ $side }}" class="h-4 w-4 accent-violet-600" @checked($now === $side)> <span>{{ __('ad_rating.write.'.$side) }}</span></label>
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>
                <x-form.textarea name="body" :label="__('ad_rating.fields.body')" :value="$rating?->body" rows="3" :maxlength="AdRatings::BODY" :help="__('ad_rating.write.body_help')" />
                <button type="submit" class="btn-primary h-11 w-full justify-center">{{ __('ad_rating.write.'.($rating ? 'change' : 'send')) }}</button>
                <p class="text-xs text-gray-500">{{ __('ad_rating.write.note', ['days' => $days]) }}</p>
            </form>
        @endif
        <p class="text-sm"><a href="{{ route('account.ad_chats.show', $chat) }}" class="font-medium text-violet-700 hover:underline">← {{ __('ad_rating.write.back') }}</a></p>
    </section>
</x-layouts.site>
