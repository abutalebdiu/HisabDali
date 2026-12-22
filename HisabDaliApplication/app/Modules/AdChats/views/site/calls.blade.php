{{-- M80.05 Who wants to be called about one's own ads (/account/messages/calls). Needs $calls and $numbers (may numbers be shown). Added by hand (batch 20). --}}
@php use App\Support\Display; @endphp
<x-layouts.site :title="__('ad_chat.call.title')">
    @include('site.partials.page-head', ['heading' => __('ad_chat.call.title'), 'intro' => __('ad_chat.call.intro'), 'parent' => [__('ad_chat.title'), route('account.ad_chats.index')]])
    <section class="mx-auto max-w-4xl space-y-5 px-4 py-8">
        @if (session('status'))<p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>@endif
        @if (! $numbers)<p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('ad_chat.call.no_numbers') }}</p>@endif
        @if ($calls->isEmpty())
            <p class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm">{{ __('ad_chat.call.empty') }}</p>
        @else
            <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white px-5 shadow-sm">
                @foreach ($calls as $call)
                    <li class="flex flex-wrap items-center gap-3 py-4 text-sm">
                        <span class="min-w-0 flex-1">
                            <span class="font-medium text-gray-900">{{ $call->asker?->name }}</span>
                            @if ($call->isWaiting() && $numbers && $call->asker?->mobile)<a href="tel:{{ $call->asker->mobile }}" class="ml-2 text-base font-bold text-emerald-800">{{ Display::digits($call->asker->localMobile()) }}</a>@endif
                            <span class="block break-words text-gray-600">{{ $call->ad?->shownTitle() }} · {{ __('ad_chat.call.times.'.$call->time_of_day) }} · {{ Display::digits($call->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</span>
                        </span>
                        @if ($call->isWaiting())
                            <form method="POST" action="{{ route('account.ad_calls.done', $call) }}">@csrf<button type="submit" class="btn-primary">{{ __('ad_chat.call.done') }}</button></form>
                            <form method="POST" action="{{ route('account.ad_calls.block', $call) }}">@csrf<button type="submit" class="btn-secondary">{{ __('ad_chat.call.block') }}</button></form>
                        @else<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ __('ad_chat.call.was_done') }}</span>@endif
                    </li>
                @endforeach
            </ul>
            {{ $calls->links() }}
        @endif
    </section>
</x-layouts.site>
