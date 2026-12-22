{{-- M15.14 One vehicle or big machine for its seller: state, days in the shop, the fee, sold and the way to the sale. Added by hand (batch 17). --}}
@php
    use App\Modules\BigListings\Models\BigListingFee;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $date = fn ($at) => Display::date($at?->copy()->timezone('Asia/Dhaka'));
    $text = $listing->stopped_by_admin ? 'stopped' : $listing->status;
    $waiting = $fees->first(fn (BigListingFee $f) => $f->isPending());
@endphp
<x-layouts.panel :title="$listing->title()">
    <a href="{{ route('panel.big_listings.index') }}" class="btn-link !px-0 text-sm">← {{ __('big_listings.title') }}</a>
    <div class="mt-1 mb-4 flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold">{{ $listing->title() }}</h1>
        @if ($big->isSold())<span class="rounded-full bg-gray-800 px-2 py-0.5 text-xs font-medium text-white">{{ __('big_listings.sold') }}</span>
        @else @include('listings::online_listings._status', ['listing' => $listing])@endif
        @if ($listing->isEditable())
            @allowed('commerce.seller.listing.update')
            <a href="{{ route('panel.big_listings.edit', $listing) }}" class="btn-secondary sm:ml-auto">{{ __('ui.edit') }}</a>
            @endallowed
        @endif
    </div>

    <section class="card mb-4 space-y-2 text-sm text-gray-700">
        <p>
            @if ($big->isSold()){{ __('big_listings.sold_text', ['date' => $date($big->sold_at)]) }}
            @elseif ($listing->hold_reason === 'fee'){{ __('big_listings.msg.pay_first') }}
            @elseif ($listing->holdLabel() !== null){{ __('online_listings.msg.live_held', ['why' => $listing->holdLabel()]) }}
            @else{{ __('online_listings.state_text.'.$text) }}@endif
        </p>
        @if ($listing->status_reason)<p><span class="font-medium">{{ __('online_listings.reason') }}:</span> {{ $listing->status_reason }}</p>@endif
        @if ($why !== null)
            <p class="text-amber-800">{{ __('sellers.not_publish.'.$why) }}
                @allowed('commerce.seller.profile.view')<a href="{{ route('panel.seller.show') }}" class="font-medium underline">{{ __('online_listings.seller_link') }}</a>@endallowed</p>
        @endif
        <p class="text-gray-600">{{ __('big_listings.calls', ['count' => Display::number($big->calls)]) }}</p>
        <div class="flex flex-wrap gap-2 pt-1">
            @allowed('commerce.seller.listing.update')
            @if (! $big->isSold())
                @foreach ($listing->sellerActions() as $action)
                    @php $on = in_array($action, ['submit', 'resume'], true); @endphp
                    <form method="POST" action="{{ route('panel.big_listings.state', $listing) }}">
                        @csrf
                        <input type="hidden" name="action" value="{{ $on ? 'submit' : 'pause' }}">
                        <button type="submit" class="{{ $on ? 'btn-primary' : 'btn-secondary' }}" @disabled($on && $missing !== [])>{{ __('online_listings.actions.'.$action) }}</button>
                    </form>
                @endforeach
            @endif
            @foreach (['renew' => $mayRenew, 'sold' => ! $big->isSold() && $listing->first_live_at !== null, 'not_sold' => $big->isSold()] as $what => $can)
                @if ($can)
                    <form method="POST" action="{{ route('panel.big_listings.mark', $listing) }}" @if ($what === 'sold') onsubmit="return confirm(@js(__('big_listings.confirm_sold')))" @endif>
                        @csrf
                        <input type="hidden" name="what" value="{{ $what }}">
                        <button type="submit" class="{{ $what === 'renew' ? 'btn-primary' : 'btn-secondary' }}">{{ __('big_listings.actions.'.$what) }}</button>
                    </form>
                @endif
            @endforeach
            @endallowed
            @if ($big->isSold())
                @allowed('core.sales.sale.create')
                <form method="POST" action="{{ route('panel.big_listings.sale', $listing) }}">@csrf<button type="submit" class="btn-primary">{{ __('big_listings.actions.sale') }}</button></form>
                @endallowed
            @endif
            @if ($public)<a href="{{ route('shop.show', $listing->slug) }}" class="btn-link" target="_blank" rel="noopener">{{ __('online_listings.see_public') }}</a>@endif
        </div>
        @if ($big->isSold())<p class="help">{{ __('big_listings.sale_help') }}</p>@endif
    </section>

    @if ($listing->isEditable() && ! $listing->isLive() && ! $big->isSold())
        @include('listings::online_listings._missing', ['onlineListing' => $listing])
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 lg:col-span-2">
            <section class="card mb-4 text-sm" id="fee">
                <h2 class="mb-2 font-semibold">{{ __('big_listings.sections.days') }}</h2>
                <p>
                    @if ($big->on_since === null){{ __('big_listings.days.not_begun') }}
                    @elseif ($big->shown_until === null){{ __('big_listings.days.endless') }}
                    @else{{ __('big_listings.days.'.($big->isRunning() ? 'until' : 'ended'), ['date' => $date($big->shown_until)]) }}@endif
                    @if ($big->paid_days > 0) {{ __('big_listings.days.paid_wait', ['days' => Display::number($big->paid_days)]) }}@endif
                </p>
                @if ($big->shown_until !== null && $big->isRunning())<p class="help">{{ __('big_listings.days.clock') }}</p>@endif

                @if ($waiting)
                    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ __('big_listings.fee.waiting') }} ({{ Money::show($waiting->fee_paisa) }}, <span class="font-mono">{{ $waiting->txn_id }}</span>)</p>
                @elseif ($mayPay && $fee !== null)
                    <h3 class="mt-4 font-semibold">{{ __('big_listings.fee.title') }}</h3>
                    <p class="mt-1 text-gray-600">{{ __('big_listings.fee.text', ['amount' => Money::show($fee['paisa']), 'days' => Display::number($fee['days'])]) }}
                        @if ($big->isRunning()){{ __('big_listings.fee.more', ['days' => Display::number($fee['days'])]) }}@else{{ __('big_listings.fee.back') }}@endif</p>
                    @allowed('commerce.seller.dues.pay')
                    <dl class="mt-3 grid grid-cols-[6rem_1fr] gap-x-4 gap-y-1">
                        @foreach ($methods as $method)
                            <dt class="text-gray-500">{{ __('invoice_payments.options.method.'.$method) }}</dt>
                            <dd class="font-mono">{{ filled($payTo['pay_to'][$method] ?? null) ? $payTo['pay_to'][$method] : __('sms_purchases.pay_to_missing') }}</dd>
                        @endforeach
                    </dl>
                    <form method="POST" action="{{ route('panel.big_listings.pay', $listing) }}" class="mt-3" novalidate>
                        @csrf
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-form.select name="method" :label="__('invoice_payments.fields.method')" :value="$methods[0] ?? null" required :options="collect(__('invoice_payments.options.method'))->only($methods)->all()" />
                            <x-form.text name="sender_account" :label="__('invoice_payments.fields.sender_account')" required maxlength="20" :help="__('sms_payments.help.sender_account')" />
                            <x-form.text name="txn_id" :label="__('invoice_payments.fields.txn_id')" required maxlength="30" :help="__('sms_payments.help.txn_id')" />
                            <x-form.date name="paid_on" :label="__('invoice_payments.fields.paid_on')" :value="now('Asia/Dhaka')->toDateString()" required />
                        </div>
                        <button type="submit" class="btn-primary mt-4">{{ __('big_listings.fee.send') }}</button>
                    </form>
                    @endallowed
                @endif

                @if ($fees->isNotEmpty())
                    <h3 class="mt-4 font-semibold">{{ __('big_listings.fee.list') }}</h3>
                    <ul class="divide-y divide-gray-100">
                        @foreach ($fees as $row)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ Display::date($row->paid_on) }} · {{ $row->methodLabel() }} · <span class="font-mono">{{ $row->txn_id }}</span> · {{ Money::show($row->fee_paisa) }}</span>
                                @include('billing::invoice_payments._status', ['status' => $row->state])
                                @if ($row->state === BigListingFee::REJECTED)<span class="basis-full text-rose-700">{{ $row->note }}</span>@endif</li>
                        @endforeach
                    </ul>
                @endif
            </section>
            @include('listings::online_listings._details')
        </div>
        <aside>
            <section class="card">
                <h2 class="mb-3 font-semibold">{{ __('sellers.history.title') }}</h2>
                @include('sellers::partials.history', ['history' => $history, 'forAdmin' => false])
            </section>
        </aside>
    </div>
    @include('listings::online_listings._photos', ['onlineListing' => $listing, 'edit' => false])
</x-layouts.panel>
