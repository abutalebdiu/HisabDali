{{-- M80.17 For the poster: answers that fit the question to press, the way to mark the ad as sold, and a proposal by the AI. Needs $chat. Added by hand (batch 48). --}}
@php
    use App\Modules\AdWriter\Support\AdAnswers; use App\Modules\AdWriter\Support\AdPayers; use App\Modules\AdWriter\Support\AdReplies; use App\Modules\AdWriter\Support\AdWriterSettings; use Illuminate\Support\Str;
    $quick = AdAnswers::to($chat); $why = AdReplies::whyNot($chat, auth()->user());
@endphp
@if (AdAnswers::shouldMark($chat))
    <p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('ad_writer.mark_sold') }} <a href="{{ route('account.ads.show', $chat->ad) }}#sold" class="font-medium underline">{{ __('ad_writer.mark_sold_link') }}</a></p>
@endif
@if ($quick !== null)
    <section class="mt-4 rounded-xl border border-violet-200 bg-violet-50 p-4">
        <h2 class="text-sm font-semibold text-violet-950">{{ __('ad_writer.quick.'.$quick['asked']) }}</h2>
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach ($quick['answers'] as $answer)
                <form method="POST" action="{{ route('account.ad_chats.write', $chat) }}">
                    @csrf
                    @if ($answer['ready'] !== null)<input type="hidden" name="ready" value="{{ $answer['ready'] }}">@else<input type="hidden" name="body" value="{{ $answer['words'] }}">@endif
                    <button type="submit" class="rounded-lg border border-violet-300 bg-white px-3 py-2 text-left text-sm font-medium text-violet-900 hover:bg-violet-100">{{ $answer['words'] }}</button>
                </form>
            @endforeach
        </div>
    </section>
@endif
@error('ai')<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">{{ $message }}</p>@enderror
@if (session('ai_reply'))<p class="mt-3 rounded-lg bg-violet-50 px-3 py-2 text-sm text-violet-900" role="status">{{ __('ad_writer.reply.filled') }}@if (AdWriterSettings::isSample()) {{ __('ad_writer.sample') }}@endif</p>@endif
@if ($why === null)
    <details class="mt-3 text-sm text-gray-700">
        <summary class="cursor-pointer font-medium text-violet-800">{{ __('ad_writer.reply.open') }}</summary>
        <form method="POST" action="{{ route('account.ad_chats.draft', $chat) }}">
            @csrf
            <input type="hidden" name="ai_key" value="{{ Str::uuid() }}">
            <p class="mt-2">{{ __('ad_writer.reply.notice') }}</p>
            @include('ad_writer::partials.payers', ['payers' => AdPayers::choices(auth()->user(), AdWriterSettings::REPLY)])
            <button type="submit" class="btn-secondary mt-3">{{ __('ad_writer.reply.button') }}</button>
        </form>
    </details>
@elseif ($why === 'consent' && AdPayers::choices(auth()->user(), AdWriterSettings::REPLY) !== [] && Route::has('account.consents.index'))
    <p class="mt-3 text-sm text-gray-600">{{ __('ad_writer.no_ai.consent') }} <a href="{{ route('account.consents.index') }}" class="font-medium text-violet-700 underline">{{ __('ad_writer.to_consents') }}</a></p>
@endif
