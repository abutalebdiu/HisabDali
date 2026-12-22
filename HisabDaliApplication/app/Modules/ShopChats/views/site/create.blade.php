{{-- M20.04 The first message to a shop. Needs $subject (ChatSubject) and $why. Added by hand (batch 17). --}}
<x-layouts.shop :title="__('shop_chat.start')">
    <div class="mx-auto max-w-3xl rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
        <h1 class="text-xl font-bold text-gray-900">{{ $subject->business->name }}</h1>
        <p class="mt-1 break-words text-sm text-gray-600">{{ __('shop_chat.kinds.'.$subject->kind) }}@if ($subject->kind !== 'shop'): {{ $subject->title }}@endif</p>
        @include('shop_chats::partials.form', ['action' => route('account.chats.store'), 'hidden' => $subject->query()])
    </div>
</x-layouts.shop>
