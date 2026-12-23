{{-- M80.15 One opinion for HisabDali: what it says, what it said before, what the poster asked, and the decision. Needs $rating, $sum. Added by hand (batch 24). --}}
@php
    use App\Modules\AdRatings\Models\AdRating; use App\Modules\AdRatings\Support\AdRatings; use App\Support\Access\Access; use App\Support\Display;
    [$least, $most] = AdRatings::NOTE; $button = '!bg-indigo-600 hover:!bg-indigo-700';
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
@endphp
<x-layouts.admin :title="__('ad_rating.admin.one')">
    <a href="{{ route('admin.ad_ratings.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('ad_rating.admin.title') }}</a>
    <h1 class="mt-2 mb-4 break-words text-xl font-semibold sm:text-2xl">{{ $rating->subject }}</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card">@include('ad_ratings::partials.item', ['all' => true])</section>
            @if ($rating->report_state !== null)
                <section class="card text-sm"><h2 class="font-semibold">{{ __('ad_rating.admin.asked') }}</h2>
                    <p class="mt-1">{{ __('ad_rating.reasons.'.$rating->report_reason) }} · {{ $time($rating->reported_at) }} · {{ __('ad_rating.report_states.'.$rating->report_state) }}</p><p class="mt-1 whitespace-pre-line break-words">{{ $rating->report_note }}</p></section>
            @endif
            @if (! $rating->isHidden() && $rating->decision_note)<section class="card text-sm"><h2 class="font-semibold">{{ __('ad_rating.admin.last') }}</h2><p class="mt-1 break-words">{{ $rating->decision_note }}</p><p class="text-xs text-gray-500">{{ $time($rating->decided_at) }}</p></section>@endif
            @allowed('admin.ad_rating.moderate')
            @if ($rating->isHidden())
                <form method="POST" action="{{ route('admin.ad_ratings.show_again', $rating->id) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('ad_rating.admin.show_again') }}</h2>
                    <x-form.textarea name="note" :label="__('ad_rating.fields.note')" :minlength="$least" :maxlength="$most" required />
                    <button type="submit" class="btn-primary {{ $button }}">{{ __('ad_rating.admin.show_again') }}</button>
                </form>
            @else
                @if ($rating->report_state === AdRating::ASKED)
                    <form method="POST" action="{{ route('admin.ad_ratings.keep', $rating->id) }}" class="card space-y-3" novalidate>
                        @csrf
                        <h2 class="font-semibold">{{ __('ad_rating.admin.keep') }}</h2>
                        <x-form.textarea name="note" id="keep_note" :label="__('ad_rating.fields.note_poster')" :minlength="$least" :maxlength="$most" required />
                        <button type="submit" class="btn-primary {{ $button }}">{{ __('ad_rating.admin.keep') }}</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.ad_ratings.hide', $rating->id) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('ad_rating.admin.hide') }}</h2>
                    <p class="help">{{ __('ad_rating.admin.hide_help') }}</p>
                    <x-form.select name="reason" :label="__('ad_rating.fields.reason')" :value="$rating->report_reason" :options="__('ad_rating.reasons')" required />
                    <x-form.textarea name="note" id="hide_note" :label="__('ad_rating.fields.note_public')" :minlength="$least" :maxlength="$most" required />
                    <button type="submit" class="btn-danger">{{ __('ad_rating.admin.hide') }}</button>
                </form>
            @endif
            @endallowed
        </div>
        <aside class="space-y-4">
            <section class="card space-y-3 text-sm">
                <p><span class="text-gray-500">{{ __('ad_rating.poster') }}:</span> {{ $rating->poster?->name }}</p>
                @if ($rating->ad)<p><span class="text-gray-500">{{ __('ad_rating.admin.ad') }}:</span> @if (Access::allows('admin.ad.view') && ! $rating->ad->isDraft())<a href="{{ route('admin.ads.show', $rating->ad) }}" class="font-mono text-indigo-700 hover:underline">{{ $rating->ad->number }}</a>@else<span class="font-mono">{{ $rating->ad->number }}</span>@endif</p>@endif
                @include('ad_ratings::partials.sum')
            </section>
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('ad_rating.admin.before') }}</h2>
                @forelse ($rating->versions as $version)
                    <div class="mt-3 border-t border-gray-100 pt-3">@include('shop_reviews::partials.stars', ['stars' => $version->stars])<span class="ml-2 text-xs text-gray-500">{{ $time($version->written_at) }}</span><p class="mt-1 whitespace-pre-line break-words">{{ $version->body }}</p></div>
                @empty
                    <p class="mt-2 text-gray-600">{{ __('ad_rating.admin.never_changed') }}</p>
                @endforelse
            </section>
        </aside>
    </div>
</x-layouts.admin>
