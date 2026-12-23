{{--
    M81.13 The list of goods on the buyer's page of a booking: write it, agree to it, look the goods over at the end. Needs $booking; loads the
    rest itself and draws nothing where there is nothing to say. Added by hand (batch 24).
--}}
@php
    use App\Modules\ServiceBookings\Models\ServiceBooking as B; use App\Modules\ServiceWarranty\Models\GoodsLine; use App\Modules\ServiceWarranty\Support\Goods; use App\Modules\ServiceWarranty\Support\Visits; use App\Support\Display;
    $goodsList = Visits::isFree($booking) || in_array($booking->state, [B::REQUESTED, B::PICK], true) ? null : Goods::of($booking);
    $goodsNeeded = in_array($booking->state, [B::REQUESTED, ...B::GOING_ON], true) && Goods::needed($booking);
    $goodsWrite = ! Visits::isFree($booking) && Goods::mayWrite($booking, $goodsList); $goodsFull = $goodsList !== null && $goodsList->lines->isNotEmpty();
    $g = fn (string $key, array $fill = []) => __('service_warranty.goods.'.$key, $fill);
@endphp
@if ($booking->state === B::REQUESTED && $goodsNeeded)
    <p class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 text-sm text-gray-700 shadow-sm">{{ $g('later') }}</p>
@elseif ($goodsWrite || $goodsFull)
    <section @class(['mt-5 rounded-2xl border bg-white p-5 shadow-sm', 'border-amber-400 ring-1 ring-amber-400' => $goodsNeeded && $goodsWrite, 'border-gray-200' => ! ($goodsNeeded && $goodsWrite)]) id="goods">
        @if ($goodsWrite && ! $goodsNeeded && ! $goodsFull)
            <details @if ($errors->hasAny(['goods', 'goods_many', 'goods_name', 'goods_quantity', 'goods_photo'])) open @endif>
                <summary class="flex h-10 cursor-pointer items-center font-medium text-gray-700 hover:text-gray-900">{{ $g('make') }}</summary>
                <p class="mt-1 text-sm text-gray-600">{{ $g('optional') }}</p>
                @include('service_warranty::partials.goods_form', ['action' => route('services.goods.add', $booking->number), 'side' => 'buyer'])
            </details>
        @else
            <h2 class="flex flex-wrap items-center justify-between gap-2 font-semibold text-gray-900">{{ $g('title') }} @if ($goodsFull)<a href="{{ route('services.goods.paper', $booking->number) }}" class="text-sm font-medium text-teal-700 hover:underline">{{ $g('print') }}</a>@endif</h2>
            @if ($goodsNeeded && $goodsWrite)<p class="mt-2 text-sm text-amber-900">{{ $g('needed') }}</p>@endif
            @if ($goodsList !== null && ! $goodsList->isAgreed() && ! $goodsWrite)<p class="mt-2 text-sm text-gray-700">{{ $g('not_agreed') }}</p>@endif
            @if ($goodsFull)
                @include('service_warranty::partials.goods', ['list' => $goodsList, 'photo' => 'services.goods.photo', 'number' => $booking->number, 'remove' => $goodsWrite ? 'services.goods.remove' : null])
                @include('service_warranty::partials.goods_state', ['list' => $goodsList, 'side' => 'buyer'])
                @if ($goodsWrite && $goodsList->buyer_agreed_at === null)
                    <form method="POST" action="{{ route('services.goods.agree', $booking->number) }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="version" value="{{ $goodsList->version }}">
                        <button type="submit" class="inline-flex h-14 w-full items-center justify-center rounded-xl bg-teal-600 px-6 text-lg font-semibold text-white hover:bg-teal-700">{{ $g('agree') }}</button>
                        <p class="mt-2 text-sm text-gray-600">{{ $g('agree_note') }}</p>
                    </form>
                @endif
                <p class="mt-3 text-xs text-gray-500">@if ($goodsList->started_at === null && in_array($booking->state, Goods::OPEN, true)){{ $g('code_means') }} @endif{{ $g('law') }}</p>
            @else
                <p class="mt-2 text-sm text-gray-600">{{ $g('empty') }}</p>
            @endif
            @if ($goodsWrite)@include('service_warranty::partials.goods_form', ['action' => route('services.goods.add', $booking->number), 'side' => 'buyer'])@endif
            @if (Goods::mayCheck($booking, $goodsList))
                <form method="POST" action="{{ route('services.goods.check', $booking->number) }}" class="mt-5 border-t border-gray-100 pt-4" novalidate>
                    @csrf
                    <h3 class="font-semibold text-gray-900">{{ $g('check') }}</h3>
                    <p class="mt-1 text-sm text-gray-600">{{ $g('check_note') }}</p>
                    @error('results')<p class="error">{{ $message }}</p>@enderror
                    @foreach ($goodsList->lines as $line)
                        <fieldset class="mt-3 rounded-xl bg-gray-50 p-3 text-sm">
                            <legend class="float-left mb-1 w-full font-medium text-gray-900">{{ $line->name }} × {{ Display::number($line->quantity) }}</legend>
                            <div class="flex clear-both flex-wrap gap-x-4 gap-y-1">
                                @foreach (GoodsLine::RESULTS as $result)<label class="inline-flex h-10 items-center gap-2"><input type="radio" name="results[{{ $line->getKey() }}][result]" value="{{ $result }}" @checked(old('results.'.$line->getKey().'.result', 'arrived') === $result) class="h-5 w-5"> {{ $g('results.'.$result) }}</label>@endforeach
                            </div>
                            <label class="mt-1 block"><span class="sr-only">{{ $g('result_note') }}</span><input type="text" name="results[{{ $line->getKey() }}][note]" value="{{ old('results.'.$line->getKey().'.note') }}" maxlength="200" placeholder="{{ $g('result_note') }}" class="input"></label>
                        </fieldset>
                    @endforeach
                    <button type="submit" class="mt-4 inline-flex h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700 sm:w-auto">{{ $g('check_save') }}</button>
                </form>
            @endif
            @if ($goodsList?->complaint_id)
                <p class="mt-3"><a href="{{ route('complaints.show', $goodsList->complaint()->value('number')) }}" class="font-medium text-teal-700 hover:underline">{{ $g('complaint') }}</a></p>
            @elseif ($goodsList?->checked_at && $goodsList->lines->whereIn('result', ['missing', 'broken'])->isNotEmpty())
                <form method="POST" action="{{ route('services.goods.complain', $booking->number) }}" class="mt-4 max-w-md space-y-3">
                    @csrf
                    <x-form.textarea name="complain_words" :label="$g('complain_words')" maxlength="1000" />
                    <button type="submit" class="btn-danger h-12 w-full sm:w-auto">{{ $g('complain') }}</button>
                </form>
            @endif
        @endif
    </section>
@endif
