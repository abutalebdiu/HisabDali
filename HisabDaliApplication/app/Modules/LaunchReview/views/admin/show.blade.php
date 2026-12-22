{{-- M26.05 An earlier review, only to read. Needs $review. Added by hand (batch 18). --}}
@php $time = fn ($at) => $at ? App\Support\Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.admin :title="__('launch_review.title')">
    @include('launch_review::admin._nav', ['active' => 'review'])
    <h1 class="mb-4 text-xl font-semibold">{{ __('launch_review.nav.review') }} {{ $time($review->created_at) }}</h1>
    <section class="card mb-4 text-sm">
        <p class="font-medium">{{ __('launch_review.state.'.$review->stateKey()) }}@if ($review->ended_at): {{ __('launch_review.ended_why.'.$review->ended_why) }}, {{ $time($review->ended_at) }}@endif</p>
        @if ($review->ended_note)<p class="mt-1 break-words text-gray-700">{{ $review->ended_note }}</p>@endif
        <p class="mt-1">{{ __('launch_review.sign.first') }}: {{ $review->firstSigner?->name ?? '—' }} {{ $review->sign1_at ? $time($review->sign1_at) : '' }}</p>
        <p>{{ __('launch_review.sign.second') }}: {{ $review->secondSigner?->name ?? '—' }} {{ $review->sign2_at ? $time($review->sign2_at) : '' }}</p>
        <p class="text-gray-600">{{ __('launch_review.last_look', ['time' => $time($review->checked_at)]) }}</p>
    </section>
    @include('launch_review::admin._areas', ['review' => $review, 'write' => false])
</x-layouts.admin>
