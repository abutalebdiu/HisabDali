{{-- M19.02 "The buyer was not there" with the day the seller comes again. Needs $order, $left (times left), $from (order or round). Added by hand (batch 14). --}}
@php
    use App\Modules\Delivery\Support\DeliverySettings; use App\Support\Display; use Illuminate\Support\Carbon;
    $mine = old('try_for') === (string) $order->getKey();
    $today = Carbon::now('Asia/Dhaka');
@endphp
@if ($left < 1)
    <p @class(['rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900'])>{{ __('seller_order.errors.tries_over', ['max' => Display::number(\App\Modules\Settings\ShopRules::get('delivery_tries'))]) }}</p>
@else
    <details @class(['card' => $from === 'order']) @if ($mine && $errors->hasAny(['try_reason', 'try_note', 'next_on'])) open @endif>
        <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('delivery.try.do_title') }}</summary>
        <form method="POST" action="{{ route('panel.seller_round.not_given', $order) }}" class="mt-2 max-w-xl space-y-2" novalidate>
            @csrf
            <input type="hidden" name="from" value="{{ $from }}">
            <input type="hidden" name="try_for" value="{{ $order->getKey() }}">
            <p class="text-sm text-gray-600">{{ $left === 1 ? __('delivery.try.last_help') : __('delivery.try.help', ['left' => Display::number($left)]) }}</p>
            <x-form.select name="try_reason" :id="'try_reason_'.$order->getKey()" :label="__('delivery.try.fields.try_reason')" :options="__('delivery.try.reasons')" required />
            <x-form.text name="try_note" :id="'try_note_'.$order->getKey()" :label="__('delivery.try.fields.try_note')" maxlength="300" />
            @if ($left > 1)<x-form.date name="next_on" :id="'next_on_'.$order->getKey()" :label="__('delivery.try.fields.next_on')" :value="$today->copy()->addDay()->toDateString()" :min="$today->toDateString()" :max="$today->copy()->addDays((int) DeliverySettings::get('next_try_days'))->toDateString()" required />@endif
            <button type="submit" class="btn-secondary">{{ __('delivery.try.do') }}</button>
        </form>
    </details>
@endif
