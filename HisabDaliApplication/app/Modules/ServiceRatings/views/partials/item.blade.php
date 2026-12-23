{{--
    M81.12 One rating of a buyer as everybody reads it. A hidden one keeps its place and says why. Needs $rating (with booking); $all true shows a
    hidden one as well (HisabDali and the one who wrote it); $service false leaves the name of the work out. Added by hand (batch 24).
--}}
@php use App\Support\Display; $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka')); $all ??= false; @endphp
<div class="text-sm">
    @if ($rating->isHidden())
        <p class="rounded-lg border border-dashed border-gray-300 bg-gray-50 px-3 py-2 text-gray-700">
            <span class="font-medium">{{ __('service_rating.hidden_because', ['reason' => __('service_rating.reasons.'.$rating->hidden_reason)]) }}</span>
            <span class="block break-words">{{ $rating->decision_note }}</span>
            <span class="mt-1 block text-xs text-gray-500">{{ $day($rating->hidden_at) }} · {{ __('service_rating.'.($rating->counts() ? 'still_counts' : 'not_counted')) }}</span>
        </p>
    @endif
    @if (! $rating->isHidden() || $all)
        <p @class(['flex flex-wrap items-center gap-x-3 gap-y-1', 'mt-2' => $rating->isHidden()])>
            @include('service_ratings::partials.stars', ['stars' => $rating->stars])
            @if ($rating->side === 'buyer')<span class="font-medium text-gray-900">{{ $rating->personLabel() }}</span>@endif
            <span class="text-xs text-gray-500">{{ $day($rating->written_at) }}</span>
        </p>
        @if (($service ?? true) && $rating->booking)<p class="mt-1 text-gray-600">{{ $rating->booking->words() }}</p>@endif
        @if ($rating->wordLabels() !== [])<p class="mt-1 flex flex-wrap gap-1.5">@foreach ($rating->wordLabels() as $word)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ $word }}</span>@endforeach</p>@endif
        @if (filled($rating->body))<p class="mt-1 whitespace-pre-line break-words text-gray-800">{{ $rating->body }}</p>@endif
        @if ($rating->answer !== null)
            <div class="mt-2 rounded-lg bg-gray-50 px-3 py-2"><p class="text-xs font-medium text-gray-600">{{ __('service_rating.answer_of') }} · {{ $day($rating->answered_at) }}</p><p class="mt-1 whitespace-pre-line break-words text-gray-800">{{ $rating->answer }}</p></div>
        @endif
    @endif
</div>
