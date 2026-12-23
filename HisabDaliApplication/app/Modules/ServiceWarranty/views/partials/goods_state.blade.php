{{-- M81.13 Who agreed to the list, how the work began with it, and what became of the goods. Needs $list, $side (whose page it is). Added by hand (batch 24). --}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display;
    $own = $side === 'buyer' ? $list->buyer_agreed_at : $list->provider_agreed_at; $other = $side === 'buyer' ? $list->provider_agreed_at : $list->buyer_agreed_at; $bad = $list->lines->whereIn('result', ['missing', 'broken'])->count();
@endphp
<div class="mt-3 space-y-1 text-sm">
    @if ($list->isAgreed())
        <p class="font-medium text-emerald-800">{{ __('service_warranty.goods.fixed', ['time' => W::time($list->agreed_at)]) }}</p>
        @if ($list->started_at)<p class="text-gray-700">{{ __('service_warranty.goods.'.($list->start_code ? 'began_code' : 'began'), ['time' => W::time($list->started_at)]) }}</p>@endif
    @elseif ($own)
        <p class="text-gray-900">{{ __('service_warranty.goods.you_agreed', ['time' => W::time($own)]) }} {{ __('service_warranty.goods.wait_'.($side === 'buyer' ? 'provider' : 'buyer')) }}</p>
    @elseif ($other)
        <p class="rounded-lg bg-amber-50 px-3 py-2 font-medium text-amber-900">{{ __('service_warranty.goods.other_agreed') }}</p>
    @endif
    @if ($list->checked_at)<p @class(['font-medium', 'text-emerald-800' => $bad === 0, 'text-rose-800' => $bad > 0])>{{ __('service_warranty.goods.checked', ['time' => W::time($list->checked_at)]) }} {{ $bad === 0 ? __('service_warranty.goods.all_fine') : __('service_warranty.goods.bad', ['count' => Display::number($bad)]) }}</p>@endif
</div>
