{{-- M80.15 One opinion as everybody reads it; a hidden one keeps its place and says why. Needs $rating; $all true shows a hidden one as well (its writer, HisabDali). Added by hand (batch 24). --}}
@php use App\Support\Display; $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka')); $all ??= false; @endphp
<div class="text-sm">
    @if ($rating->isHidden())
        <p class="rounded-lg border border-dashed border-gray-300 bg-gray-50 px-3 py-2 text-gray-700">
            <span class="font-medium">{{ __('ad_rating.hidden_because', ['reason' => __('ad_rating.reasons.'.$rating->hidden_reason)]) }}</span>
            <span class="block break-words">{{ $rating->decision_note }}</span>
            <span class="mt-1 block text-xs text-gray-500">{{ $day($rating->hidden_at) }} · {{ __('ad_rating.'.($rating->counts() ? 'still_counts' : 'not_counted')) }}</span>
        </p>
    @endif
    @if (! $rating->isHidden() || $all)
        <p @class(['flex flex-wrap items-center gap-x-3 gap-y-1', 'mt-2' => $rating->isHidden()])>
            @include('shop_reviews::partials.stars', ['stars' => $rating->stars])
            <span class="font-medium text-gray-900">{{ $rating->personLabel() }}</span>
            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">{{ __('ad_rating.basis.'.$rating->basis) }}</span>
            <span class="text-xs text-gray-500">{{ $day($rating->written_at) }}@if ($rating->changed_at) · {{ __('ad_rating.changed', ['date' => $day($rating->changed_at)]) }}@endif</span>
        </p>
        <p class="mt-1 break-words text-xs text-gray-500">{{ __('ad_rating.on_ad', ['title' => $rating->subject]) }}</p>
        @if ($answers = $rating->answers())
            <ul class="mt-2 flex flex-wrap gap-2 text-xs">@foreach ($answers as $word => $yes)<li @class(['rounded-full px-2 py-0.5', 'bg-emerald-50 text-emerald-800' => $yes, 'bg-rose-50 text-rose-800' => ! $yes])>{{ __('ad_rating.words.'.$word.'.'.($yes ? 'yes' : 'no')) }}</li>@endforeach</ul>
        @endif
        @if (filled($rating->body))<p class="mt-2 whitespace-pre-line break-words text-gray-800">{{ $rating->body }}</p>@endif
        @if ($rating->answer !== null)
            <div class="mt-2 rounded-lg bg-gray-50 px-3 py-2"><p class="text-xs font-medium text-gray-600">{{ __('ad_rating.answer_of_poster') }} · {{ $day($rating->answered_at) }}</p><p class="mt-1 whitespace-pre-line break-words text-gray-800">{{ $rating->answer }}</p></div>
        @endif
    @endif
</div>
