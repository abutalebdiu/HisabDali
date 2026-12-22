{{-- M20.03 One review for HisabDali: what it says, what it said before, what the seller asked, and the decision. Needs $review, $returned. Added by hand (batch 17). --}}
@php
    use App\Modules\ShopReviews\Models\ShopReview; use App\Modules\ShopReviews\Support\ReviewSettings; use App\Support\Display;
    [$least, $most] = (array) ReviewSettings::get('note'); $button = '!bg-indigo-600 hover:!bg-indigo-700';
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
@endphp
<x-layouts.admin :title="__('shop_review.admin.one')">
    <a href="{{ route('admin.reviews.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('shop_review.admin.title') }}</a>
    <h1 class="mt-2 mb-4 text-xl font-semibold sm:text-2xl">{{ $review->line?->title() }}</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card">@include('shop_reviews::partials.item', ['photoRoute' => 'admin.reviews.photo'])</section>
            @if ($review->report_state !== null)
                <section class="card text-sm"><h2 class="font-semibold">{{ __('shop_review.admin.asked') }}</h2>
                    <p class="mt-1">{{ __('shop_review.reasons.'.$review->report_reason) }} · {{ $time($review->reported_at) }} · {{ __('shop_review.report_states.'.$review->report_state) }}</p><p class="mt-1 whitespace-pre-line break-words">{{ $review->report_note }}</p></section>
            @endif
            @if (! $review->isHidden() && $review->decision_note)<section class="card text-sm"><h2 class="font-semibold">{{ __('shop_review.admin.last') }}</h2><p class="mt-1 break-words">{{ $review->decision_note }}</p><p class="text-xs text-gray-500">{{ $time($review->decided_at) }}</p></section>@endif

            @allowed('admin.review.decide')
            @if ($review->isHidden())
                <form method="POST" action="{{ route('admin.reviews.show_again', $review->id) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('shop_review.admin.show_again') }}</h2>
                    <x-form.textarea name="note" :label="__('shop_review.fields.note')" :minlength="$least" :maxlength="$most" required />
                    <button type="submit" class="btn-primary {{ $button }}">{{ __('shop_review.admin.show_again') }}</button>
                </form>
            @else
                @if ($review->report_state === ShopReview::ASKED)
                    <form method="POST" action="{{ route('admin.reviews.keep', $review->id) }}" class="card space-y-3" novalidate>
                        @csrf
                        <h2 class="font-semibold">{{ __('shop_review.admin.keep') }}</h2>
                        <x-form.textarea name="note" id="keep_note" :label="__('shop_review.fields.note_seller')" :minlength="$least" :maxlength="$most" required />
                        <button type="submit" class="btn-primary {{ $button }}">{{ __('shop_review.admin.keep') }}</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.reviews.hide', $review->id) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('shop_review.admin.hide') }}</h2>
                    <p class="help">{{ __('shop_review.admin.hide_help') }}</p>
                    <x-form.select name="reason" :label="__('shop_review.fields.reason')" :value="$review->report_reason" :options="__('shop_review.reasons')" required />
                    <x-form.textarea name="note" id="hide_note" :label="__('shop_review.fields.note_public')" :minlength="$least" :maxlength="$most" required />
                    <button type="submit" class="btn-danger">{{ __('shop_review.admin.hide') }}</button>
                </form>
            @endif
            @endallowed
        </div>
        <aside class="space-y-4">
            <section class="card space-y-2 text-sm">
                <p><span class="text-gray-500">{{ __('shop_review.admin.seller') }}:</span> {{ $review->business?->name }}</p>
                <p><span class="text-gray-500">{{ __('shop_review.admin.order') }}:</span> @if ($review->order?->shopOrder && Route::has('admin.shop_orders.show') && App\Support\Access\Access::allows('admin.shop_order.view'))<a href="{{ route('admin.shop_orders.show', $review->order->shopOrder->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $review->order->number }}</a>@else<span class="font-mono">{{ $review->order?->number }}</span>@endif</p>
            </section>
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('shop_review.admin.before') }}</h2>
                @forelse ($review->versions as $version)
                    <div class="mt-3 border-t border-gray-100 pt-3">@include('shop_reviews::partials.stars', ['stars' => $version->stars])<span class="ml-2 text-xs text-gray-500">{{ $time($version->written_at) }}</span><p class="mt-1 whitespace-pre-line break-words">{{ $version->body }}</p>@if ($version->photos > 0)<p class="text-xs text-gray-500">{{ __('shop_review.admin.had_photos', ['count' => Display::number($version->photos)]) }}</p>@endif</div>
                @empty
                    <p class="mt-2 text-gray-600">{{ __('shop_review.admin.never_changed') }}</p>
                @endforelse
            </section>
        </aside>
    </div>
</x-layouts.admin>
