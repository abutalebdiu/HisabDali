{{-- M81.12 One rating for HisabDali: what it says, what stood there before, what the provider asked, the other side's, and the decision. Needs $rating, $other (or null). Added by hand (batch 24). --}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceRatings\Models\ServiceRating; use App\Support\Access\Access; use Carbon\CarbonImmutable;
    $form = fn (string $do, array $more) => ['form' => $do, 'action' => route('admin.service_ratings.'.$do, $rating->getKey()), 'title' => __('service_rating.admin.'.$do), 'button' => __('service_rating.admin.'.$do), 'help' => __('service_rating.admin.'.$do.'_help')] + $more;
    $board = Access::allows('admin.service_booking.view');
@endphp
<x-layouts.admin :title="__('service_rating.admin.one')">
    <a href="{{ route('admin.service_ratings.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('service_rating.admin.title') }}</a>
    <h1 class="mt-2 mb-4 text-xl font-semibold sm:text-2xl">{{ __('service_rating.admin.'.($rating->side === ServiceRating::BUYER ? 'of_provider' : 'of_buyer'), ['name' => $rating->provider?->name]) }}</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card">@include('service_ratings::partials.item', ['all' => true])@unless ($rating->isOpen())<p class="mt-2 text-sm text-gray-600">{{ __('service_rating.admin.closed_text') }}</p>@endunless</section>
            @if ($rating->report_state !== null)
                <section class="card text-sm"><h2 class="font-semibold">{{ __('service_rating.admin.asked') }}</h2><p class="mt-1">{{ __('service_rating.reasons.'.$rating->report_reason) }} · {{ W::time($rating->reported_at) }} · {{ __('service_rating.report_states.'.$rating->report_state) }}</p><p class="mt-1 whitespace-pre-line break-words">{{ $rating->report_note }}</p></section>
            @endif
            @if (! $rating->isHidden() && $rating->decision_note)<section class="card text-sm"><h2 class="font-semibold">{{ __('service_rating.admin.last') }}</h2><p class="mt-1 break-words">{{ $rating->decision_note }}</p><p class="text-xs text-gray-500">{{ W::time($rating->decided_at) }}</p></section>@endif
            @allowed('admin.service_rating.moderate')
                <section class="card space-y-2">
                    @if ($rating->isHidden())
                        @include('service_ratings::partials.note_form', $form('show_again', ['tone' => 'primary']))
                    @else
                        @if ($rating->report_state === ServiceRating::ASKED)@include('service_ratings::partials.note_form', $form('keep', ['tone' => 'primary']))@endif
                        @include('service_ratings::partials.note_form', $form('hide', ['tone' => 'danger', 'reasons' => __('service_rating.reasons'), 'reason' => $rating->report_reason]))
                    @endif
                </section>
            @endallowed
        </div>
        <aside class="space-y-4">
            <section class="card space-y-1 text-sm">
                <p>@if ($board && $rating->booking)<a href="{{ route('admin.service_board.show', $rating->booking->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $rating->booking->number }}</a>@else<span class="font-mono">{{ $rating->booking?->number }}</span>@endif</p>
                <p><a href="{{ route('admin.service_ratings.provider', $rating->service_provider_id) }}" class="text-indigo-700 hover:underline">{{ $rating->provider?->name }}</a></p>
            </section>
            @if ($other)<section class="card"><h2 class="mb-2 text-sm font-semibold">{{ __('service_rating.admin.other') }}</h2>@include('service_ratings::partials.item', ['rating' => $other, 'all' => true, 'service' => false])</section>@endif
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('service_rating.admin.before') }}</h2>
                @forelse (array_reverse((array) $rating->earlier) as $old)
                    <div class="mt-3 border-t border-gray-100 pt-3">@include('service_ratings::partials.stars', ['stars' => (int) $old['stars']]) <span class="text-xs text-gray-500">{{ W::time(CarbonImmutable::parse($old['at'])) }}</span><p class="mt-1 whitespace-pre-line break-words">{{ $old['body'] ?? '' }}</p></div>
                @empty
                    <p class="mt-2 text-gray-600">{{ __('service_rating.admin.never_changed') }}</p>
                @endforelse
            </section>
        </aside>
    </div>
</x-layouts.admin>
