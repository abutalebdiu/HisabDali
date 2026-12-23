{{-- M80.15 "আমার খোঁজ" (/account/ad_searches): every kept search with what is new, on and off, how to hear. Needs $searches (AdSearches::list), $most, $smsOffered, $open. Added by hand (batch 24). --}}
@php use App\Modules\AdSearches\Support\AdSearches; use App\Support\Display; $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka')); $button = 'inline-flex h-10 items-center justify-center whitespace-nowrap rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50'; @endphp
<x-layouts.site :title="__('ad_search.title')">
    @include('site.partials.page-head', ['heading' => __('ad_search.title'), 'intro' => __('ad_search.intro'), 'parent' => [__('account.menu'), route('account.home')]])
    <section class="mx-auto max-w-4xl space-y-5 px-4 py-8">
        @if (session('status'))<p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</p>@endif
        @if (! $open)<p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('ad_search.errors.off') }}</p>@endif
        @if ($searches->isEmpty())
            <div class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm"><p>{{ __('ad_search.empty') }}</p><a href="{{ route('ads.index') }}" class="btn-primary mt-3 h-11">{{ __('ad_search.browse') }}</a></div>
        @else
            <p class="text-sm text-gray-600">{{ __('ad_search.count', ['count' => Display::number($searches->count()), 'max' => Display::number($most)]) }}</p>
            <ul class="space-y-3">
                @foreach ($searches as $search)
                    @php $id = $search->getKey(); $ad = $search->last_ad; @endphp
                    <li id="s-{{ $id }}" @class(['scroll-mt-24 rounded-2xl border border-gray-200 p-4 shadow-sm', 'bg-white' => $search->is_on, 'bg-gray-50' => ! $search->is_on])>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="min-w-0 break-words font-semibold text-gray-900">{{ $search->name }}</h2>
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-emerald-50 text-emerald-800' => $search->is_on, 'bg-gray-200 text-gray-700' => ! $search->is_on])>{{ __('ad_search.'.($search->is_on ? 'is_on' : ($search->ended_at ? 'ended' : 'is_off'))) }}</span>
                            @if ($search->fresh > 0)<span class="rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('ad_search.fresh', ['count' => Display::number($search->fresh)]) }}</span>@endif
                        </div>
                        <p class="mt-1 break-words text-sm text-gray-600">{{ implode(' · ', AdSearches::says(AdSearches::filters($search))) }}</p>
                        @if ($ad)
                            <p class="mt-2 text-sm text-gray-700">{{ __('ad_search.last') }} <a href="{{ route('ads.show', $ad->slug) }}" class="break-words font-medium text-violet-700 hover:underline">{{ $ad->title }}</a> · <span class="font-semibold text-emerald-700">{{ $ad->priceLabel() }}</span></p>
                        @else
                            <p class="mt-2 text-sm text-gray-500">{{ __('ad_search.nothing_yet') }}</p>
                        @endif
                        @if ($search->is_on)<p class="mt-1 text-xs text-gray-500">{{ __('ad_search.ends_on', ['date' => $day(AdSearches::endsOn($search))]) }}</p>
                        @elseif ($search->ended_at)<p class="mt-1 text-xs text-gray-500">{{ __('ad_search.ended_on', ['date' => $day($search->ended_at)]) }}</p>@endif
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a href="{{ route('account.ad_searches.open', $id) }}" class="{{ $button }} !border-violet-500 !text-violet-800">{{ __('ad_search.see') }}</a>
                            @if ($search->is_on && $search->warned_at)<form method="POST" action="{{ route('account.ad_searches.go_on', $id) }}">@csrf<button type="submit" class="{{ $button }} !border-emerald-600 !text-emerald-700">{{ __('ad_search.go_on') }}</button></form>@endif
                            <form method="POST" action="{{ route('account.ad_searches.set', $id) }}">@csrf<input type="hidden" name="on" value="{{ $search->is_on ? 0 : 1 }}"><button type="submit" class="{{ $button }}">{{ __('ad_search.'.($search->is_on ? 'turn_off' : 'turn_on')) }}</button></form>
                            <form method="POST" action="{{ route('account.ad_searches.destroy', $id) }}">@csrf @method('DELETE')<button type="submit" class="{{ $button }} !text-red-700">{{ __('ad_search.delete') }}</button></form>
                        </div>
                        <details class="mt-3">
                            <summary class="cursor-pointer text-sm font-medium text-gray-700">{{ __('ad_search.edit') }}</summary>
                            <form method="POST" action="{{ route('account.ad_searches.update', $id) }}" class="mt-3 max-w-xl space-y-3">
                                @csrf
                                @method('PUT')
                                <div><label for="name_{{ $id }}" class="label">{{ __('ad_search.fields.name') }}</label><input id="name_{{ $id }}" name="name" value="{{ $search->name }}" maxlength="60" class="input h-11"></div>
                                @include('ad_searches::partials.how', ['id' => 'how_'.$id, 'how' => $search->how, 'sms' => $search->with_sms])
                                <button type="submit" class="btn-primary h-11">{{ __('ui.save') }}</button>
                            </form>
                        </details>
                    </li>
                @endforeach
            </ul>
        @endif
        <p class="text-xs text-gray-500">{{ __('ad_search.only_people') }}</p>
    </section>
</x-layouts.site>
