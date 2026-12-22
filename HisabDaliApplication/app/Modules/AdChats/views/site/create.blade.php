{{-- M80.06 The first message about an ad. Needs $ad and $why. Added by hand (batch 20). --}}
<x-layouts.market :title="__('ad_chat.box.chat')" active="ads" :sample="false">
    <div class="mx-auto max-w-3xl space-y-5">
        @include('ad_chats::partials.safety')
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h1 class="break-words text-xl font-bold text-gray-900">{{ $ad->contact_name }}</h1>
            <p class="mt-1 break-words text-sm text-gray-600"><a href="{{ route('ads.show', $ad->slug) }}" class="font-medium text-violet-700 hover:underline">{{ __('ad_chat.about', ['title' => $ad->title]) }}</a> · {{ $ad->priceLabel() }}</p>
            @include('ad_chats::partials.form', ['action' => route('account.ad_chats.store', $ad->getKey()), 'side' => 'buyer'])
        </section>
    </div>
</x-layouts.market>
