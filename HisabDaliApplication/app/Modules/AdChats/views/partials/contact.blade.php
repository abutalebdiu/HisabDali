{{--
    M80.05 The ways to get in touch on the page of an ad: number, WhatsApp, message, a price, call me back. Needs $ad. Nothing shows on
    one's own ad or on one that is over. Every button is a plain form or link; signed out or with a number that was never proved they lead
    there first and back to the ad. The number stands in the page only right after its own press. Added by hand (batch 20).
--}}
@php
    use App\Modules\AccountSecurity\Support\Mobile; use App\Modules\AdChats\Models\AdCall; use App\Modules\AdChats\Support\AdContacts; use App\Support\Display;
    $box = AdContacts::box(auth('web')->user(), $ad); $why = $box['why']; $ways = $box['ways']; $first = in_array($why, ['login', 'prove', 'age'], true);
    $number = $why === null && $ways['number'] && session('ad_number') === (string) $ad->getKey() ? Mobile::normalize($ad->contact_mobile) : null;
    $wide = 'h-11 w-full justify-center';
@endphp
@if (! in_array($why, ['own', 'gone'], true))
<div id="contact" class="space-y-2">
    @error('contact')<p class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
    @if ($why !== null && ! $first)
        <p class="rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('ad_chat.errors.'.$why) }}</p>
    @else
        @if ($number !== null)
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-center" role="status">
                <p class="text-xs text-emerald-900">{{ __('ad_chat.box.number_is') }} · {{ $ad->contact_name }}</p>
                <a href="tel:{{ $number }}" class="text-xl font-bold tracking-wide text-emerald-900">{{ Display::digits(Mobile::local($number)) }}</a>
            </div>
        @elseif ($ways['number'])
            @if ($first)<a href="{{ route('ads.contact', $ad->getKey()) }}" rel="nofollow" class="btn-primary {{ $wide }}">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.number') }}</a>
            @else<form method="POST" action="{{ route('ads.number', $ad->getKey()) }}">@csrf<button type="submit" class="btn-primary {{ $wide }}">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.number') }}</button></form>@endif
        @endif
        @if ($ways['whatsapp'])
            @if ($first)<a href="{{ route('ads.contact', $ad->getKey()) }}" rel="nofollow" class="btn-secondary {{ $wide }}">@include('site.partials.icon', ['name' => 'phone', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.whatsapp') }}</a>
            @else<form method="POST" action="{{ route('ads.whatsapp', $ad->getKey()) }}">@csrf<button type="submit" class="btn-secondary {{ $wide }}">@include('site.partials.icon', ['name' => 'phone', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.whatsapp') }}</button></form>@endif
        @endif
        @if ($ways['chat'])
            <a href="{{ $first ? route('ads.contact', $ad->getKey()) : ($box['chat'] ? route('account.ad_chats.show', $box['chat']).'#last' : route('account.ad_chats.create', $ad->getKey())) }}" rel="nofollow" class="btn-secondary {{ $wide }}">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.'.($box['chat'] ? 'chat_open' : 'chat')) }}</a>
        @endif
        @if ($ways['offer'])
            @if ($first)
                <a href="{{ route('ads.contact', $ad->getKey()) }}" rel="nofollow" class="btn-secondary {{ $wide }}">@include('site.partials.icon', ['name' => 'cash', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.offer') }}</a>
            @else
                <details class="rounded-lg border border-gray-300 bg-white" @if ($errors->has('price')) open @endif>
                    <summary class="flex h-11 cursor-pointer items-center justify-center gap-2 text-sm font-medium text-gray-700">@include('site.partials.icon', ['name' => 'cash', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.offer') }}</summary>
                    <form method="POST" action="{{ route('ads.offer', $ad->getKey()) }}" class="space-y-3 border-t border-gray-100 p-3" novalidate>
                        @csrf
                        <x-form.number name="price" :id="'offer_price'" :label="__('ad_chat.offer.price')" :decimals="0" :help="__('ad_chat.offer.help', ['price' => $ad->priceLabel()])" class="h-11" required />
                        <button type="submit" class="btn-primary {{ $wide }}">{{ __('ad_chat.offer.send') }}</button>
                    </form>
                </details>
            @endif
        @endif
        @if ($ways['call'])
            @if ($first)
                <a href="{{ route('ads.contact', $ad->getKey()) }}" rel="nofollow" class="btn-secondary {{ $wide }}">@include('site.partials.icon', ['name' => 'clock', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.call') }}</a>
            @elseif ($box['call'])
                <div class="rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900">
                    <p>{{ __('ad_chat.call.waits', ['time' => __('ad_chat.call.times.'.$box['call']->time_of_day)]) }}</p>
                    <form method="POST" action="{{ route('ads.call.back', $ad->getKey()) }}">@csrf @method('DELETE')<button type="submit" class="mt-1 font-medium underline">{{ __('ad_chat.call.back') }}</button></form>
                </div>
            @else
                <details class="rounded-lg border border-gray-300 bg-white" @if ($errors->has('time')) open @endif>
                    <summary class="flex h-11 cursor-pointer items-center justify-center gap-2 text-sm font-medium text-gray-700">@include('site.partials.icon', ['name' => 'clock', 'class' => 'h-4 w-4']) {{ __('ad_chat.box.call') }}</summary>
                    <form method="POST" action="{{ route('ads.call', $ad->getKey()) }}" class="space-y-3 border-t border-gray-100 p-3" novalidate>
                        @csrf
                        <x-form.select name="time" :id="'call_time'" :label="__('ad_chat.call.time')" value="any" :options="collect(AdCall::TIMES)->mapWithKeys(fn ($t) => [$t => __('ad_chat.call.times.'.$t)])" class="h-11" required />
                        <p class="text-xs text-gray-600">{{ __('ad_chat.call.gives', ['mobile' => Display::digits(Mobile::masked(auth('web')->user()->mobile))]) }}</p>
                        <button type="submit" class="btn-primary {{ $wide }}">{{ __('ad_chat.call.send') }}</button>
                    </form>
                </details>
            @endif
        @endif
        @if ($first)<p class="text-xs text-gray-500">{{ __('ad_chat.box.login_note') }}</p>@endif
        @if (! $ways['number'] && $ways['chat'])<p class="text-xs text-gray-500">{{ __('ad_chat.box.only_chat') }}</p>
        @elseif ($ways['number'] && ! $first)<p class="text-xs text-gray-500">{{ __('ad_chat.box.counted') }}</p>@endif
        <p class="text-xs font-medium text-amber-800">{{ __('ad_chat.box.never_first') }}</p>
    @endif
</div>
@endif
