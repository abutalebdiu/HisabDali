{{--
    PG-P16, PG-P17 The buyer's order (M17.02 to M17.06): thank you when it
    was just placed, then every seller's part with its steps, goods, money
    and what the buyer can do now. Needs $order (ShopOrder) and $parts, each
    with part, seller, returns and canReturn. Added by hand (batch 13).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SellerOrders\Models\SellerOrder; use App\Modules\ShopOrders\Support\OrderInvoice;
    use App\Modules\Stock\Support\Num; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $status = $order->status();
@endphp

<x-layouts.shop :title="$order->number">
    <div class="mx-auto max-w-3xl space-y-5">
        @if (session('placed'))
            @include('site.partials.checkout-steps', ['step' => 2])
            <section class="rounded-3xl border border-gray-200 bg-white p-8 text-center shadow-sm" role="status">
                <span class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-emerald-600 text-white">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-8 w-8'])</span>
                <p class="mt-5 text-2xl font-bold text-gray-900">{{ __('site.checkout.thanks_title') }}</p>
                <p class="mx-auto mt-2 max-w-md text-gray-600">{{ __('site.checkout.thanks_text') }}</p>
            </section>
        @endif

        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-xl font-bold text-gray-900">{{ __('site.checkout.order_number') }} <span class="font-mono text-emerald-800">{{ $order->number }}</span></h1>
                @include('shop_orders::partials.status', ['status' => $status])
            </div>
            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                <div class="min-w-0"><dt class="text-gray-500">{{ __($order->buyer_address ? 'site.checkout.deliver_to' : 'site.checkout.contact') }}</dt><dd class="mt-1 font-medium text-gray-900">{{ $order->buyer_name }} · {{ Display::digits((string) preg_replace('/^\+88/', '', $order->buyer_mobile)) }}</dd>@if ($order->buyer_address)<dd class="break-words text-gray-600">{{ $order->buyer_address }}, {{ $order->areaLabel() }}</dd>@endif</div>
                <div><dt class="text-gray-500">{{ __('site.checkout.paid_by') }}</dt><dd class="mt-1 font-medium text-gray-900">{{ __('site.checkout.payments.'.$order->payment_method.'.title') }}</dd></div>
                <div><dt class="text-gray-500">{{ __('site.shop.total') }}</dt><dd class="mt-1 text-base font-bold text-emerald-700">{{ Money::show($order->liveTotalPaisa()) }}</dd><dd class="text-xs text-gray-500">{{ $time($order->placed_at) }}</dd></div>
            </dl>
        </section>

        @include('online_payments::partials.pay', ['order' => $order])

        @error('order')<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror

        @foreach ($parts as ['part' => $part, 'seller' => $seller, 'returns' => $returns, 'canReturn' => $canReturn])
            @php $mine = old('part') === $part->number; @endphp
            <section id="{{ $part->number }}" class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-gray-900">@if ($seller['url'] ?? null)<a href="{{ $seller['url'] }}" class="hover:text-emerald-700">{{ $seller['name'] }}</a>@else{{ $seller['name'] ?? $part->business?->name }}@endif <span class="ml-1 font-mono text-sm font-normal text-gray-500">{{ $part->number }}</span></h2>
                    @include('seller_orders::seller_orders.badge', ['order' => $part])
                </div>
                @include('shop_orders::partials.part-state', ['part' => $part])
                @include('order_changes::partials.buyer', ['part' => $part])
                @include('delivery::partials.buyer', ['part' => $part])

                <ul class="mt-4 divide-y divide-gray-100 border-t border-gray-100 text-sm">
                    @foreach ($part->lines as $line)
                        <li class="flex justify-between gap-3 py-2"><span class="min-w-0 flex-1">{{ $line->title() }}, {{ $line->qtyText() }}@if ($line->isChanged())<span class="block text-xs text-amber-800">{{ __('seller_order.real.ordered', ['qty' => $line->qtyText($line->ordered_qty), 'rate' => Money::show($line->ordered_rate_paisa)]) }}</span>@endif</span><span class="shrink-0">{{ Money::show($line->amount_paisa) }}</span></li>
                    @endforeach
                    @if ($part->vat_paisa > 0)<li class="flex justify-between py-2 text-gray-600"><span>{{ __('shop_order.vat') }}</span><span>{{ Money::show($part->vat_paisa) }}</span></li>@endif
                    <li class="flex justify-between py-2 text-gray-600"><span>{{ __('shop_order.methods.'.$part->method) }}@if ($part->heavy_paisa > 0)<span class="block text-xs">{{ __('seller_order.heavy_included', ['amount' => Money::show($part->heavy_paisa)]) }}</span>@endif</span><span>{{ $part->delivery_paisa === 0 ? __('site.shop.free') : Money::show($part->delivery_paisa) }}</span></li>
                    <li class="flex justify-between py-2 font-semibold"><span>{{ __('site.shop.total') }}</span><span>{{ Money::show($part->total_paisa) }}</span></li>
                </ul>

                @include('coupons::partials.order', ['order' => $part, 'side' => 'buyer'])
                @include('online_payments::partials.part', ['part' => $part, 'side' => 'buyer'])
                @include('shop_reviews::partials.buyer', ['order' => $order, 'part' => $part])

                @foreach ($returns as $return)
                    <div class="mt-3 rounded-xl bg-gray-50 px-4 py-3 text-sm">
                        <p class="flex flex-wrap justify-between gap-2"><span class="font-medium text-gray-900">{{ __('order_returns.singular') }} <span class="font-mono">{{ $return->number }}</span></span><span class="text-gray-700">{{ __('shop_order.return_state.'.$return->state) }}</span></p>
                        <p class="mt-1 text-gray-600">@foreach ($return->lines as $line){{ $line->line?->title() }}, {{ $line->qtyText() }}@if (! $loop->last) · @endif @endforeach</p>
                        @if (filled($return->answer_note))<p class="mt-1 break-words text-gray-700">{{ __('order_return.answer') }}: {{ $return->answer_note }}</p>@endif
                        @if ($return->refund_paisa > 0)<p class="mt-1 font-medium text-emerald-800">{{ __('order_return.refunded', ['total' => Money::show($return->refund_paisa)]) }}</p>@endif
                        @if ($return->isOpen())<form method="POST" action="{{ route('shop.order.return.withdraw', [$order->number, $part->number]) }}" class="mt-2">@csrf<button type="submit" class="btn-link !px-0">{{ __('order_return.buyer.withdraw') }}</button></form>@endif
                    </div>
                @endforeach

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    @if ($part->state === SellerOrder::HANDED_OVER && $part->buyer_got_at === null)
                        <form method="POST" action="{{ route('shop.order.got', [$order->number, $part->number]) }}">@csrf<button type="submit" class="btn-primary h-10">{{ __('shop_order.got') }}</button></form>
                    @endif
                    @if (OrderInvoice::exists($part))<a href="{{ route('shop.order.invoice', [$order->number, $part->number]) }}" target="_blank" class="btn-secondary h-10">{{ __('order_invoice.'.($part->isSold() ? 'open' : 'open_slip')) }}</a>@endif
                </div>

                @if ($part->isOpen() || $part->state === SellerOrder::UNPAID)
                    <details class="mt-3" @if ($mine && $errors->has('reason')) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-gray-600 hover:text-gray-900">{{ __('shop_order.cancel_title') }}</summary>
                        <form method="POST" action="{{ route('shop.order.cancel', [$order->number, $part->number]) }}" class="mt-3 max-w-md space-y-3">
                            @csrf
                            <input type="hidden" name="part" value="{{ $part->number }}">
                            <x-form.select name="reason" id="cancel_{{ $part->number }}" :label="__('shop_order.cancel_reason')" :options="__('shop_order.cancel_reasons')" required />
                            <button type="submit" class="btn-danger">{{ __('shop_order.cancel') }}</button>
                        </form>
                    </details>
                @endif

                @if ($canReturn !== [])
                    <details class="mt-3" @if ($mine && $errors->any()) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-gray-600 hover:text-gray-900">{{ __('order_return.buyer.title') }}</summary>
                        <form method="POST" action="{{ route('shop.order.return', [$order->number, $part->number]) }}" class="mt-3 max-w-md space-y-3" novalidate>
                            @csrf
                            <input type="hidden" name="part" value="{{ $part->number }}">
                            <p class="text-sm text-gray-600">{{ __('order_return.buyer.help') }}</p>
                            @foreach ($canReturn as $id => $row)
                                <x-form.number :name="'lines['.$id.']'" :label="__('order_return.buyer.qty', ['item' => $row['line']->title(), 'qty' => Display::quantity(Num::format($row['left'], 3)).' '.$row['line']->unit_label])" :help="__('order_return.buyer.until', ['time' => $time($row['until'])])" :decimals="3" />
                            @endforeach
                            <x-form.select name="reason" id="return_{{ $part->number }}" :label="__('order_return.buyer.reason')" :options="array_intersect_key(__('order_returns.options.reason'), array_flip(array_merge(...array_values(array_map(fn ($r) => $r['reasons'], $canReturn)))))" required />
                            <x-form.textarea name="note" id="note_{{ $part->number }}" :label="__('order_return.buyer.note')" maxlength="500" class="h-20" />
                            <button type="submit" class="btn-primary">{{ __('order_return.buyer.ask') }}</button>
                        </form>
                    </details>
                @endif

                @include('shop_chats::partials.start', ['listing' => null, 'store' => null, 'order' => $part])
                @include('complaints::partials.buyer', ['order' => $order, 'part' => $part])
                @include('disputes::partials.buyer', ['order' => $order, 'part' => $part])
                @include('buyer_entries::partials.part', ['part' => $part])
            </section>
        @endforeach

        @include('order_messages::partials.order', ['order' => $order])

        <div class="grid gap-3 sm:grid-cols-2">
            @auth('web')<a href="{{ route('account.orders') }}" class="btn-secondary h-12 justify-center">{{ __('account.orders.title') }}</a>@endauth
            <a href="{{ route('shop.products') }}" class="btn-secondary h-12 justify-center">{{ __('site.shop.keep_shopping') }}</a>
        </div>

        @guest('web')
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                <p>{{ __('shop_order.keep_number', ['number' => $order->number]) }} <a href="{{ route('shop.order_status', ['number' => $order->number]) }}" class="font-medium underline">{{ __('seller_order.public.title') }}</a></p>
                <p class="mt-2">{{ __('account.order_account') }}: <a href="{{ route('register') }}" class="font-medium underline">{{ __('account.order_account_button') }}</a></p>
            </div>
        @endguest
    </div>
</x-layouts.shop>
