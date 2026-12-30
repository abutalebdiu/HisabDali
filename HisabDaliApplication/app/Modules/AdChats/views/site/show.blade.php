{{-- M80.06 One talk about an ad, for the poster and for the one who asked. Needs $chat, $viewer, $messages, $older, $latest, $why, $shut, $block, $offer, $report, $shown. Added by hand (batch 20). --}}
@php use App\Modules\AdChats\Models\AdChat; use App\Modules\Classifieds\Models\Ad; $other = $chat->nameOf(AdChat::other($viewer)); $photo = $shown ? $chat->ad->photos->first() : null; @endphp
<x-layouts.market :title="$other" active="ads" :sample="false">
    <div class="mx-auto max-w-3xl space-y-5">
        <a href="{{ route('account.ad_chats.index') }}" class="text-sm font-medium text-violet-700 hover:underline">← {{ __('ad_chat.title') }}</a>
        @include('ad_chats::partials.safety')
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <div class="mb-5 flex items-start gap-3">
                @if ($photo)<img src="{{ route('ads.photo', [$photo, 'small']) }}" alt="" class="h-14 w-16 shrink-0 rounded-lg border border-gray-200 object-cover">@endif
                <div class="min-w-0">
                    <h1 class="break-words text-xl font-bold text-gray-900">{{ $other }} @if (App\Modules\IdentityChecks\Support\Identity::isVerified($chat->personOf(AdChat::other($viewer))))@include('identity_checks::partials.mark')@endif</h1>
                    <p class="break-words text-sm text-gray-600">
                        @if ($shown)<a href="{{ route('ads.show', $chat->ad->slug) }}" class="font-medium text-violet-700 hover:underline">{{ $chat->subject }}</a> · {{ $chat->ad->priceLabel() }}
                        @else{{ $chat->subject }} · <span class="font-medium">{{ __('ad_chat.'.($chat->ad?->state === Ad::SOLD ? 'ad_sold' : 'ad_gone')) }}</span>@endif
                    </p>
                </div>
            </div>
            @include('ad_chats::partials.thread', ['photoRoute' => 'account.ad_chats.photo', 'showRoute' => 'account.ad_chats.show', 'freshRoute' => 'account.ad_chats.fresh'])
            @if ($offer)<div class="mt-5">@include('ad_chats::partials.offer')</div>@endif
            {{-- M80.17 (batch 48): answers that fit the question, and a proposal by the AI; only for the poster. --}}
            <span id="write"></span>
            @includeWhen($viewer === AdChat::POSTER && $why === null, 'ad_writer::partials.answers')
            @include('safe_deals::partials.chat')
            @include('ad_chats::partials.form', ['action' => route('account.ad_chats.write', $chat), 'side' => $viewer])
        </section>
        @include('ad_ratings::partials.chat')
        <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5 text-sm shadow-sm">
            @if ($block !== 'stopped')
                <form method="POST" action="{{ route('account.ad_chats.block', $chat) }}">
                    @csrf
                    <input type="hidden" name="on" value="{{ $block === 'you_blocked' ? 0 : 1 }}">
                    <button type="submit" class="btn-secondary">{{ __('ad_chat.block.'.($block === 'you_blocked' ? 'off' : 'on')) }}</button>
                    @if ($block !== 'you_blocked')<p class="help">{{ __('ad_chat.block.help') }}</p>@endif
                </form>
            @endif
            @if ($report?->isOpen())
                <p class="rounded-xl bg-amber-50 px-4 py-3 text-amber-900">{{ __('ad_chat.report.waits') }}</p>
            @else
                @if ($report !== null)<p class="rounded-xl bg-gray-50 px-4 py-3 text-gray-700">{{ __('ad_chat.report.decided') }}<span class="mt-1 block break-words">{{ $report->answer }}</span></p>@endif
                <details @if ($errors->has('reason') || $errors->has('note')) open @endif>
                    <summary class="cursor-pointer font-medium text-gray-700">{{ __('ad_chat.report.open') }}</summary>
                    <form method="POST" action="{{ route('account.ad_chats.report', $chat) }}" class="mt-3 max-w-md space-y-3" novalidate>
                        @csrf
                        <p class="text-gray-600">{{ __('ad_chat.report.help') }}</p>
                        <x-form.select name="reason" :label="__('ad_chat.report.reason')" :options="__('ad_chat.reasons')" required />
                        <x-form.textarea name="note" :label="__('ad_chat.report.note')" maxlength="500" />
                        <button type="submit" class="btn-primary">{{ __('ad_chat.report.send') }}</button>
                    </form>
                </details>
            @endif
        </section>
    </div>
</x-layouts.market>
