{{-- M80.02 One of the poster's own ads that was sent (/account/ads/{ad}). Needs $ad, $photos. Added by hand (batch 19). --}}
@php use App\Support\Display; $url = fn ($photo, $size) => route('ads.photo', [$photo, $size]); $note = __('classifieds.mine.state_note'); @endphp
<x-layouts.site :title="$ad->shownTitle()">
    <section class="mx-auto max-w-3xl space-y-5 px-4 py-8">
        <a href="{{ route('account.ads') }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __('classifieds.mine.title') }}</a>
        <p class="flex flex-wrap items-center gap-2 text-sm text-gray-600">@include('classifieds::partials.state') <span class="font-mono">{{ $ad->number }}</span> · {{ __('classifieds.mine.sent_on', ['date' => Display::date($ad->submitted_at->copy()->timezone('Asia/Dhaka'))]) }}</p>
        @isset($note[$ad->state])<p class="rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900">{{ $note[$ad->state] }}</p>@endisset
        @if ($ad->admin_reason)<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('classifieds.mine.reason', ['reason' => $ad->admin_reason]) }}</p>@endif
        @include('classifieds::partials.ad')
        @include('classifieds::partials.mine_buttons')
    </section>
</x-layouts.site>
