{{-- M20.03 Reviews of the seller's goods (/panel/reviews): read, answer once, ask HisabDali to look. Needs $reviews, $returned, $sum, $tab, $counts, $search. Added by hand (batch 17). --}}
@php use App\Modules\ShopReviews\Support\ReviewSettings; [$least, $most] = (array) ReviewSettings::get('note'); @endphp
<x-layouts.panel :title="__('shop_review.panel.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('shop_review.panel.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('shop_review.panel.intro') }} <a href="{{ route('shop.reviews.rules') }}" class="underline" target="_blank" rel="noopener">{{ __('shop_review.rules_link') }}</a></p>
    @if ($sum->reviews > 0 || $sum->hidden > 0)<section class="card mb-4">@include('shop_reviews::partials.sum', ['shop' => true])</section>@endif
    @include('sellers::partials.status_tabs', ['route' => 'panel.reviews.index', 'statuses' => __('shop_review.panel.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('panel.reviews.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('shop_review.panel.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('panel.reviews.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($reviews->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('shop_review.panel.empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($reviews as $review)
                @php $mine = old('form') === (string) $review->id; @endphp
                <li id="r-{{ $review->id }}" class="card scroll-mt-24">
                    <p class="mb-2 text-sm font-medium"><a href="{{ route('panel.seller_orders.show', $review->order) }}" class="hover:underline">{{ $review->line?->title() }} <span class="font-mono font-normal text-gray-500">{{ $review->order?->number }}</span></a></p>
                    @include('shop_reviews::partials.item')
                    @if ($review->report_state !== null)
                        <p class="mt-2 text-sm text-gray-600">{{ __('shop_review.report_states.'.$review->report_state) }} ({{ __('shop_review.reasons.'.$review->report_reason) }})@if ($review->report_state === 'kept' && $review->decision_note)<span class="block break-words">HisabDali: {{ $review->decision_note }}</span>@endif</p>
                    @endif
                    @allowed('commerce.seller.order.update')
                    @if (! $review->isHidden())
                        <div class="mt-3 space-y-2">
                            @if ($review->answer === null)
                                <details @if ($mine && $errors->has('answer')) open @endif>
                                    <summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('shop_review.panel.answer') }}</summary>
                                    <form method="POST" action="{{ route('panel.reviews.answer', $review->id) }}" class="mt-2 max-w-xl space-y-2">
                                        @csrf
                                        <input type="hidden" name="form" value="{{ $review->id }}">
                                        <label for="answer_{{ $review->id }}" class="label">{{ __('shop_review.fields.answer') }}</label>
                                        <textarea id="answer_{{ $review->id }}" name="answer" rows="3" maxlength="{{ (int) ReviewSettings::get('body') }}" class="input" required>{{ $mine ? old('answer') : '' }}</textarea>
                                        @if ($mine)@error('answer')<p class="error">{{ $message }}</p>@enderror @endif
                                        <p class="help">{{ __('shop_review.panel.answer_help') }}</p>
                                        <button type="submit" class="btn-primary">{{ __('shop_review.panel.answer_send') }}</button>
                                    </form>
                                </details>
                            @endif
                            @if ($review->report_state === null)
                                <details @if ($mine && $errors->hasAny(['reason', 'note'])) open @endif>
                                    <summary class="cursor-pointer text-sm text-gray-600">{{ __('shop_review.panel.report') }}</summary>
                                    <form method="POST" action="{{ route('panel.reviews.report', $review->id) }}" class="mt-2 max-w-xl space-y-2">
                                        @csrf
                                        <input type="hidden" name="form" value="{{ $review->id }}">
                                        <p class="help">{{ __('shop_review.panel.report_help') }}</p>
                                        <label for="reason_{{ $review->id }}" class="label">{{ __('shop_review.fields.reason') }}</label>
                                        <select id="reason_{{ $review->id }}" name="reason" class="input" required><option value="">{{ __('ui.select_one') }}</option>@foreach (__('shop_review.reasons') as $key => $label)<option value="{{ $key }}" @selected($mine && old('reason') === $key)>{{ $label }}</option>@endforeach</select>
                                        @if ($mine)@error('reason')<p class="error">{{ $message }}</p>@enderror @endif
                                        <label for="note_{{ $review->id }}" class="label">{{ __('shop_review.fields.note') }}</label>
                                        <textarea id="note_{{ $review->id }}" name="note" rows="2" minlength="{{ $least }}" maxlength="{{ $most }}" class="input" required>{{ $mine ? old('note') : '' }}</textarea>
                                        @if ($mine)@error('note')<p class="error">{{ $message }}</p>@enderror @endif
                                        <button type="submit" class="btn-secondary">{{ __('shop_review.panel.report_send') }}</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    @endif
                    @endallowed
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $reviews->links() }}</div>
    @endif
</x-layouts.panel>
