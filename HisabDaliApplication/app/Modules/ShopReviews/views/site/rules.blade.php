{{-- M20.03 The written rules of reviews, with how many HisabDali has hidden and why (/shop/reviews). Needs $everywhere. Added by hand (batch 17). --}}
@php use App\Modules\ShopReviews\Support\ReviewSettings; use App\Support\Display; $n = fn (string $key) => Display::number((int) ReviewSettings::get($key)); @endphp
<x-layouts.shop :title="__('shop_review.rules_title')">
    <div class="mx-auto max-w-3xl space-y-5">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('shop_review.rules_title') }}</h1>
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <ul class="list-disc space-y-2 pl-5 text-gray-800">
                @foreach (__('shop_review.rules') as $rule)<li>{{ strtr($rule, [':write' => $n('write_days'), ':edit' => $n('edit_days'), ':from' => $n('shown_from')]) }}</li>@endforeach
            </ul>
        </section>
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-gray-900">{{ __('shop_review.figures_title') }}</h2>
            <dl class="mt-2 divide-y divide-gray-100 text-sm">
                <div class="flex justify-between gap-3 py-2"><dt>{{ __('shop_review.figures_all') }}</dt><dd class="font-medium">{{ Display::number($everywhere['reviews']) }}</dd></div>
                @foreach ($everywhere['hidden'] as $reason => $count)<div class="flex justify-between gap-3 py-2"><dt>{{ __('shop_review.figures_hidden', ['reason' => __('shop_review.reasons.'.$reason)]) }}</dt><dd class="font-medium">{{ Display::number($count) }}</dd></div>@endforeach
            </dl>
        </section>
    </div>
</x-layouts.shop>
