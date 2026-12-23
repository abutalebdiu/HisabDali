{{-- M81.13 The list of goods on the provider's page of a booking. Needs $booking, $ask, $mine; loads the rest itself and draws nothing where there is nothing to say. Added by hand (batch 24). --}}
@php
    use App\Modules\ServiceBookings\Models\ServiceBooking as B; use App\Modules\ServiceWarranty\Support\Goods; use App\Modules\ServiceWarranty\Support\Visits; use App\Support\Access\Access;
    $goodsHere = $mine && ! Visits::isFree($booking); $goodsList = $goodsHere ? Goods::of($booking) : null; $goodsNeeded = $goodsHere && in_array($booking->state, B::GOING_ON, true) && Goods::needed($booking);
    $goodsWrite = $goodsHere && Goods::mayWrite($booking, $goodsList) && Access::allows('commerce.service.job.work'); $goodsFull = $goodsList !== null && $goodsList->lines->isNotEmpty();
    $g = fn (string $key, array $fill = []) => __('service_warranty.goods.'.$key, $fill);
@endphp
@if ($goodsWrite || $goodsFull)
    <section @class(['card', 'border-amber-300' => $goodsNeeded && $goodsWrite]) id="goods">
        @if ($goodsWrite && ! $goodsNeeded && ! $goodsFull)
            <details @if ($errors->hasAny(['goods', 'goods_many', 'goods_name', 'goods_quantity', 'goods_photo'])) open @endif>
                <summary class="cursor-pointer text-sm font-medium">{{ $g('make') }}</summary>
                <p class="mt-2 text-sm text-gray-600">{{ $g('optional') }}</p>
                @include('service_warranty::partials.goods_form', ['action' => route('panel.service_goods.add', $booking->number), 'side' => 'provider'])
            </details>
        @else
            <h2 class="flex flex-wrap items-center justify-between gap-2 font-semibold">{{ $g('title') }} @if ($goodsFull)<a href="{{ route('panel.service_goods.paper', $booking->number) }}" class="btn-link !px-0 text-sm">{{ $g('print') }}</a>@endif</h2>
            @if ($goodsNeeded && $goodsWrite)<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $g('needed') }}</p>@endif
            @if ($goodsList !== null && ! $goodsList->isAgreed() && ! in_array($booking->state, Goods::OPEN, true))<p class="mt-2 text-sm text-gray-700">{{ $g('not_agreed') }}</p>@endif
            @if ($goodsFull)
                @include('service_warranty::partials.goods', ['list' => $goodsList, 'photo' => 'panel.service_goods.photo', 'number' => $booking->number, 'remove' => $goodsWrite ? 'panel.service_goods.remove' : null])
                @include('service_warranty::partials.goods_state', ['list' => $goodsList, 'side' => 'provider'])
                @if ($goodsWrite && $goodsList->provider_agreed_at === null)
                    <form method="POST" action="{{ route('panel.service_goods.agree', $booking->number) }}" class="mt-4 max-w-md space-y-3" novalidate>
                        @csrf
                        <input type="hidden" name="version" value="{{ $goodsList->version }}">
                        <x-form.text name="person" :label="$g('person')" :value="auth()->user()?->name" maxlength="100" required />
                        <button type="submit" class="btn-primary h-14 w-full text-lg sm:w-auto sm:px-10">{{ $g('agree') }}</button>
                        <p class="text-sm text-gray-600">{{ $g('agree_note') }}</p>
                    </form>
                @endif
                <p class="mt-3 text-xs text-gray-500">{{ $g('law') }}</p>
            @else
                <p class="mt-2 text-sm text-gray-600">{{ $g('empty') }}</p>
            @endif
            @if ($goodsWrite)@include('service_warranty::partials.goods_form', ['action' => route('panel.service_goods.add', $booking->number), 'side' => 'provider'])@endif
        @endif
    </section>
@endif
