{{-- M19.04 One parcel: its facts, its way and what the seller can do. Needs $parcel with courier, order and steps, $canMove. Added by hand (batch 17). --}}
@php
    use App\Modules\Couriers\Models\Parcel; use App\Modules\Ledger\Support\Money; use App\Modules\SellerOrders\Models\SellerOrder; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $order = $parcel->order;
    $maySay = $canMove && $parcel->given_at !== null && $parcel->state !== Parcel::CANCELLED && ($parcel->isAway() || $order?->state === SellerOrder::HANDED_OVER);
@endphp
<x-layouts.panel :title="$parcel->invoice">
    <a href="{{ route('panel.parcels.index') }}" class="btn-link !px-0">← {{ __('parcel.title') }}</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $parcel->courier->label() }} @if ($parcel->shownNo())<span class="font-mono">{{ $parcel->shownNo() }}</span>@endif</h1>
        @include('couriers::partials.state')
    </div>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($parcel->state === Parcel::ASKED)
                <section class="card space-y-3 text-sm">
                    <p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900" role="alert">{{ __('parcel.order.asked') }}</p>
                    @if ($canMove)<form method="POST" action="{{ route('panel.parcels.look', $parcel) }}">@csrf<button type="submit" class="btn-primary">{{ __('parcel.ask_there') }}</button></form>@endif
                </section>
            @endif
            @if ($parcel->isHere() && $canMove)
                <section class="card space-y-3 text-sm">
                    <form method="POST" action="{{ route('panel.parcels.link', $parcel) }}" class="grid gap-3 sm:grid-cols-2" novalidate>
                        @csrf
                        <x-form.text name="tracking_no" :label="__('parcel.fields.tracking_no')" :value="$parcel->shownNo()" maxlength="60" :help="__('parcel.link_help')" required />
                        <div class="self-end"><button type="submit" class="btn-secondary">{{ __('parcel.link') }}</button></div>
                    </form>
                    <form method="POST" action="{{ route('panel.parcels.cancel', $parcel) }}" onsubmit="return confirm(@js(__('parcel.cancel_sure')))">@csrf<button type="submit" class="btn-danger">{{ __('parcel.cancel') }}</button>@if ($parcel->via === Parcel::SERVER)<p class="help">{{ __('parcel.cancel_help') }}</p>@endif</form>
                </section>
            @endif
            @if ($order && $order->state === SellerOrder::HANDED_OVER && in_array($parcel->state, [Parcel::DELIVERED, Parcel::PARTLY, Parcel::RETURNED, Parcel::LOST], true))
                <p class="card text-sm">{{ __('parcel.order.finish.'.$parcel->state) }} <a href="{{ route('panel.seller_orders.show', $order) }}" class="btn-link !px-0">{{ $order->number }}</a></p>
            @endif
            <section class="card">
                <h2 class="mb-3 font-semibold">{{ __('parcel.way') }}</h2>
                @include('couriers::partials.steps', ['side' => 'seller'])
                @if ($parcel->via === Parcel::SERVER && $parcel->consignment_no && ! $parcel->isOver() && $canMove)
                    <form method="POST" action="{{ route('panel.parcels.look', $parcel) }}" class="mt-4">@csrf<button type="submit" class="btn-secondary">{{ __('parcel.look') }}</button> <span class="text-xs text-gray-500">{{ __('parcel.looked', ['time' => $time($parcel->looked_at)]) }}</span></form>
                @endif
            </section>
            @if ($maySay)
                <section class="card">
                    <h2 class="font-semibold">{{ __('parcel.say_title') }}</h2>
                    <p class="help">{{ __('parcel.say_help') }}</p>
                    <form method="POST" action="{{ route('panel.parcels.say', $parcel) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
                        @csrf
                        <x-form.select name="state" :label="__('parcel.fields.state')" :options="array_intersect_key(__('parcel.states'), array_flip(Parcel::SAID))" required />
                        <x-form.date name="happened_at" :label="__('parcel.fields.happened_at')" :value="now('Asia/Dhaka')->toDateString()" />
                        <div class="sm:col-span-2"><x-form.text name="words" :label="__('parcel.fields.words')" maxlength="300" :help="__('parcel.words_help')" /></div>
                        <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
                    </form>
                </section>
            @endif
        </div>
        <section class="card h-fit text-sm">
            <dl class="space-y-2">
                <div><dt class="text-gray-500">{{ __('parcel.facts.order') }}</dt><dd>@if ($order)<a href="{{ route('panel.seller_orders.show', $order) }}" class="btn-link !px-0 font-mono">{{ $order->number }}</a>@else — @endif</dd></div>
                <div><dt class="text-gray-500">{{ __('parcel.facts.to') }}</dt><dd>{{ $order?->buyer_name }}, {{ $order?->areaLabel() }}</dd></div>
                <div><dt class="text-gray-500">{{ __('parcel.facts.cod') }}</dt><dd>{{ $parcel->cod_paisa > 0 ? Money::show($parcel->cod_paisa) : __('parcel.facts.nothing') }}</dd></div>
                @if ($parcel->charge_paisa !== null)<div><dt class="text-gray-500">{{ __('parcel.facts.charge') }}</dt><dd>{{ Money::show($parcel->charge_paisa) }}</dd></div>@endif
                @if ($parcel->grams)<div><dt class="text-gray-500">{{ __('parcel.fields.kg') }}</dt><dd>{{ Display::quantity(number_format($parcel->grams / 1000, 3, '.', '')) }}</dd></div>@endif
                @if ($parcel->consignment_no && $parcel->consignment_no !== $parcel->shownNo())<div><dt class="text-gray-500">{{ __('parcel.facts.consignment') }}</dt><dd class="font-mono">{{ $parcel->consignment_no }}</dd></div>@endif
                @if ($parcel->note)<div><dt class="text-gray-500">{{ __('parcel.fields.note') }}</dt><dd class="break-words">{{ $parcel->note }}</dd></div>@endif
                @if ($parcel->courier->phone)<div><dt class="text-gray-500">{{ __('parcel.facts.phone') }}</dt><dd>{{ Display::digits($parcel->courier->phone) }}</dd></div>@endif
                @if ($parcel->trackUrl())<div><a href="{{ $parcel->trackUrl() }}" target="_blank" rel="noopener noreferrer" class="btn-link !px-0">{{ __('parcel.follow_there') }}</a></div>@endif
            </dl>
        </section>
    </div>
</x-layouts.panel>
