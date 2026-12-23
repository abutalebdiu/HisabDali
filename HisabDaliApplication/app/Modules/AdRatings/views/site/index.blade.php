{{-- M80.15 "বিজ্ঞাপনের মতামত" (/account/ad_ratings): what others say about me, what I said and what I can still say. Needs $tab, $counts, $ratings, $waiting, $sum, $user. Added by hand (batch 24). --}}
@php use App\Modules\AdChats\Models\AdChat; use App\Modules\AdRatings\Support\AdRatings; use App\Support\Display; @endphp
<x-layouts.site :title="__('ad_rating.mine.title')">
    @include('site.partials.page-head', ['heading' => __('ad_rating.mine.title'), 'intro' => __('ad_rating.mine.intro'), 'parent' => [__('account.menu'), route('account.home')]])
    <div class="mx-auto max-w-4xl space-y-5 px-4 py-8">
        @if (session('status'))<p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</p>@endif
        <nav class="flex gap-2 overflow-x-auto" aria-label="{{ __('ad_rating.mine.title') }}">
            @foreach ($counts as $key => $n)<a href="{{ route('account.ad_ratings.index', ['about' => $key]) }}" @if ($tab === $key) aria-current="page" @endif @class(['whitespace-nowrap rounded-full px-4 py-2 text-sm ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $tab !== $key])>{{ __('ad_rating.mine.tabs.'.$key) }} ({{ Display::number($n) }})</a>@endforeach
        </nav>
        @if ($waiting->isNotEmpty())
            <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-bold text-gray-900">{{ __('ad_rating.mine.waiting') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($waiting as $chat)<li class="flex flex-wrap items-center gap-3 py-3 text-sm"><span class="min-w-0 flex-1"><span class="block break-words font-medium text-gray-900">{{ $chat->nameOf(AdChat::POSTER) }}</span><span class="block break-words text-gray-500">{{ $chat->subject }}</span></span><a href="{{ route('account.ad_ratings.write', $chat) }}" class="btn-primary h-10">{{ __('ad_rating.give') }}</a></li>@endforeach
                </ul>
            </section>
        @endif
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            @if ($tab === 'me' && $counts['me'] > 0)<div class="mb-4 border-b border-gray-100 pb-4">@include('ad_ratings::partials.sum')<p class="mt-2 text-xs text-gray-500">{{ __('ad_rating.never_deleted') }}</p></div>@endif
            @if ($ratings->isEmpty())
                <p class="text-sm text-gray-600">{{ __('ad_rating.mine.none_'.$tab) }}</p>
            @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($ratings as $rating)
                        @php $mine = old('form') === (string) $rating->id; @endphp
                        <li id="r-{{ $rating->id }}" class="scroll-mt-24 py-4">
                            @include('ad_ratings::partials.item', ['all' => $tab === 'given'])
                            @if ($tab === 'given')
                                @if ($rating->chat && AdRatings::mayChange($rating))<a href="{{ route('account.ad_ratings.write', $rating->chat) }}" class="mt-2 inline-block text-sm font-medium text-violet-700 hover:underline">{{ __('ad_rating.write.change') }}</a>@endif
                            @else
                                @if ($rating->report_state !== null)<p class="mt-2 text-sm text-gray-600">{{ __('ad_rating.report_states.'.$rating->report_state) }} ({{ __('ad_rating.reasons.'.$rating->report_reason) }})@if ($rating->report_state === 'kept' && $rating->decision_note)<span class="block break-words">HisabDali: {{ $rating->decision_note }}</span>@endif</p>@endif
                                @if (! $rating->isHidden())
                                    <div class="mt-3 space-y-2">
                                        @if ($rating->answer === null)
                                            <details @if ($mine && $errors->has('answer')) open @endif>
                                                <summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('ad_rating.mine.answer') }}</summary>
                                                <form method="POST" action="{{ route('account.ad_ratings.answer', $rating->id) }}" class="mt-2 max-w-xl space-y-2">
                                                    @csrf
                                                    <input type="hidden" name="form" value="{{ $rating->id }}">
                                                    <label for="answer_{{ $rating->id }}" class="label">{{ __('ad_rating.fields.answer') }}</label>
                                                    <textarea id="answer_{{ $rating->id }}" name="answer" rows="3" maxlength="{{ AdRatings::BODY }}" class="input" required>{{ $mine ? old('answer') : '' }}</textarea>
                                                    <p class="help">{{ __('ad_rating.mine.answer_help') }}</p>
                                                    <button type="submit" class="btn-primary h-11">{{ __('ad_rating.mine.answer') }}</button>
                                                </form>
                                            </details>
                                        @endif
                                        @if ($rating->report_state === null)
                                            <details @if ($mine && $errors->hasAny(['reason', 'note'])) open @endif>
                                                <summary class="cursor-pointer text-sm text-gray-600">{{ __('ad_rating.mine.report') }}</summary>
                                                <form method="POST" action="{{ route('account.ad_ratings.report', $rating->id) }}" class="mt-2 max-w-xl space-y-2">
                                                    @csrf
                                                    <input type="hidden" name="form" value="{{ $rating->id }}">
                                                    <p class="help">{{ __('ad_rating.mine.report_help') }}</p>
                                                    <label for="reason_{{ $rating->id }}" class="label">{{ __('ad_rating.fields.reason') }}</label>
                                                    <select id="reason_{{ $rating->id }}" name="reason" class="input h-11" required><option value="">{{ __('ui.select_one') }}</option>@foreach (__('ad_rating.reasons') as $key => $label)<option value="{{ $key }}" @selected($mine && old('reason') === $key)>{{ $label }}</option>@endforeach</select>
                                                    <label for="note_{{ $rating->id }}" class="label">{{ __('ad_rating.fields.note') }}</label>
                                                    <textarea id="note_{{ $rating->id }}" name="note" rows="2" minlength="{{ AdRatings::NOTE[0] }}" maxlength="{{ AdRatings::NOTE[1] }}" class="input" required>{{ $mine ? old('note') : '' }}</textarea>
                                                    <button type="submit" class="btn-secondary h-11">{{ __('ad_rating.mine.report_send') }}</button>
                                                </form>
                                            </details>
                                        @endif
                                    </div>
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
                {{ $ratings->links() }}
            @endif
        </section>
    </div>
</x-layouts.site>
