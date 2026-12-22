{{--
    M19.04 On the seller's order page: a packed order goes with a courier
    company, booked at its server or written by hand; later where it is.
    Needs $order, $canMove. Added by hand (batch 17).
--}}
@php
    use App\Modules\Couriers\Models\Parcel; use App\Modules\Couriers\Support\Couriers; use App\Modules\Couriers\Support\Parcels; use App\Modules\Delivery\Support\DeliveryClasses;
    use App\Modules\Ledger\Support\Money; use App\Modules\SellerOrders\Models\SellerOrder; use App\Support\Display;
    $parcel = $order->isPickup() ? null : Parcels::of($order);
    $may = $parcel === null && $canMove && $order->state === SellerOrder::PACKED && ! $order->isPickup() && in_array('courier', DeliveryClasses::carriers($order), true);
    $choices = $may ? Couriers::choices($order->business, $order) : collect();
    $can = $choices->whereNull('why');
    $chosen = (string) old('courier_id', $can->first(fn ($c) => $c->account !== null)?->courier->getKey() ?? $can->first()?->courier->getKey());
    $known = $may ? DeliveryClasses::facts($order)['milli_kg'] : 0;
@endphp
@if ($parcel !== null || $choices->isNotEmpty())
    <section id="parcel" class="card space-y-3 text-sm">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('parcel.order.title') }}</h2>@if ($parcel)@include('couriers::partials.state')@endif</div>
        @if ($parcel !== null)
            <p>{{ $parcel->courier->label() }}@if ($parcel->shownNo()) · <span class="font-mono">{{ $parcel->shownNo() }}</span>@endif · <a href="{{ route('panel.parcels.show', $parcel) }}" class="btn-link !px-0">{{ __('parcel.order.open') }}</a></p>
            @if ($parcel->state === Parcel::ASKED)
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900" role="alert">{{ __('parcel.order.asked') }}</p>
            @elseif ($parcel->state === Parcel::BOOKED && $canMove && $order->state === SellerOrder::PACKED)
                <p class="text-gray-600">{{ __('parcel.order.booked') }}</p>
                <form method="POST" action="{{ route('panel.parcels.give', $order) }}">@csrf<button type="submit" class="btn-primary">{{ __('parcel.order.give') }}</button></form>
            @elseif ($order->state === SellerOrder::HANDED_OVER && in_array($parcel->state, [Parcel::DELIVERED, Parcel::PARTLY, Parcel::RETURNED, Parcel::LOST], true))
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900" role="alert">{{ __('parcel.order.finish.'.$parcel->state) }}</p>
            @endif
        @else
            <p class="text-gray-600">{{ __('parcel.order.help') }}</p>
            @if ($can->isNotEmpty())
                <form method="POST" action="{{ route('panel.parcels.give', $order) }}" class="space-y-3" novalidate>
                    @csrf
                    <fieldset class="space-y-2">
                        <legend class="sr-only">{{ __('parcel.fields.courier_id') }}</legend>
                        @foreach ($can as $c)
                            <label class="flex items-start gap-3 rounded-lg border border-gray-200 px-3 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                                <input type="radio" name="courier_id" value="{{ $c->courier->getKey() }}" class="mt-0.5 h-4 w-4" @checked($chosen === (string) $c->courier->getKey())>
                                <span class="min-w-0 flex-1"><span class="font-medium">{{ $c->courier->label() }}</span>@if ($c->account) <span class="text-xs text-emerald-800">({{ __('parcel.order.has_server') }})</span>@endif
                                    @if ($c->charge !== null)<span class="block text-gray-600">{{ __('parcel.order.about', ['charge' => Money::show($c->charge)]) }}</span>@endif</span>
                            </label>
                        @endforeach
                    </fieldset>
                    @error('courier_id')<p class="error">{{ $message }}</p>@enderror
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-form.number name="kg" :label="__('parcel.fields.kg')" :value="$known > 0 ? number_format($known / 1000, 3, '.', '') : null" :decimals="3" />
                        <x-form.text name="tracking_no" id="parcel_tracking_no" :label="__('parcel.fields.tracking_no')" maxlength="60" :help="__('parcel.order.tracking_help')" />
                        <div class="sm:col-span-2"><x-form.text name="note" id="parcel_note" :label="__('parcel.fields.note')" maxlength="200" /></div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($can->contains(fn ($c) => $c->account !== null))<button type="submit" formaction="{{ route('panel.parcels.book', $order) }}" class="btn-primary">{{ __('parcel.order.book') }}</button>@endif
                        <button type="submit" class="{{ $can->contains(fn ($c) => $c->account !== null) ? 'btn-secondary' : 'btn-primary' }}">{{ __('parcel.order.given') }}</button>
                    </div>
                </form>
            @endif
            @if ($choices->whereNotNull('why')->isNotEmpty())
                <ul class="list-disc pl-5 text-gray-600">@foreach ($choices->whereNotNull('why') as $c)<li>{{ $c->why }}</li>@endforeach</ul>
            @endif
        @endif
    </section>
@endif
