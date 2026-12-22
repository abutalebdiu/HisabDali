{{-- M20.03 "★ ৪.৬ (১২টি রিভিউ)" under a name, linking to the reviews; nothing while too few wrote. Needs $sum and $href; $class if another. Added by hand (batch 17). --}}
@if ($sum->average() !== null)
    <a href="{{ $href }}" class="inline-flex items-center gap-1 text-sm {{ $class ?? 'text-gray-600 hover:text-emerald-700' }}"><span aria-hidden="true" class="text-amber-500">★</span> <span class="font-semibold">{{ $sum->average() }}</span> <span>({{ __('shop_review.count', ['count' => App\Support\Display::number($sum->reviews)]) }})</span></a>
@endif
