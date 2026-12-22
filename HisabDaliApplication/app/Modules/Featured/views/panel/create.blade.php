{{-- M21.03 Ask to put a product in front: first what, where and how long, then the sum and the payment. Added by hand (batch 18). --}}
@php use App\Modules\Featured\Models\FeaturedListing; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('featured.panel.new')">
    <a href="{{ route('panel.featured.index') }}" class="btn-link !px-0 text-sm">← {{ __('featured.panel.title') }}</a>
    <h1 class="mt-1 mb-4 text-xl font-semibold">{{ __('featured.panel.new') }}</h1>

    @if ($listings === [])
        <p class="card text-gray-600">{{ __('featured.panel.no_listing') }}</p>
    @else
        <form method="GET" action="{{ route('panel.featured.create') }}" class="card" novalidate>
            <h2 class="mb-3 font-semibold">{{ __('featured.panel.step_1') }}</h2>
            @if ($problem !== null)<p class="alert-error mb-4" role="alert">{{ $problem }}</p>@endif
            @foreach (['listing', 'place', 'from', 'days'] as $field)
                @error($field)<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror
            @endforeach
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="listing" :label="__('featured.fields.listing')" :value="$typed['listing']" required :options="$listings" />
                <x-form.select name="place" :label="__('featured.fields.place')" :value="$typed['place']" required :options="collect($offered)->map(fn ($paisa, $place) => __('featured.places.'.$place).' ('.__('featured.panel.a_day', ['amount' => Money::show($paisa)]).')')->all()" />
                <x-form.date name="from" :label="__('featured.fields.from')" :value="$typed['from'] ?? FeaturedListing::today()" required />
                <x-form.number name="days" :label="__('featured.fields.days')" :value="$typed['days']" :decimals="0" required />
            </div>
            <button type="submit" class="{{ $quote === null ? 'btn-primary' : 'btn-secondary' }} mt-4">{{ __('featured.panel.see_price') }}</button>
            <p class="help mt-3">{{ __('featured.panel.rules') }}</p>
        </form>
    @endif

    @if ($quote !== null)
        <section class="card mt-4" id="pay">
            <h2 class="font-semibold">{{ __('featured.panel.step_2') }}</h2>
            <p class="mt-2 text-sm">{{ $listing->title() }} · {{ __('featured.places.'.$quote['place']) }} · {{ Display::date(CarbonImmutable::parse($quote['from'])) }} – {{ Display::date(CarbonImmutable::parse($quote['to'])) }}</p>
            <p class="mt-1 text-lg font-semibold">{{ __('featured.panel.total', ['days' => Display::number($quote['days']), 'price' => Money::show($quote['day_paisa']), 'amount' => Money::show($quote['fee_paisa'])]) }}</p>
            <p class="mt-1 text-sm text-gray-600">{{ __('featured.panel.pay_help') }}</p>
            <dl class="mt-3 grid grid-cols-[6rem_1fr] gap-x-4 gap-y-1 text-sm">
                @foreach ($methods as $method)
                    <dt class="text-gray-500">{{ __('invoice_payments.options.method.'.$method) }}</dt>
                    <dd class="font-mono">{{ filled($payTo['pay_to'][$method] ?? null) ? $payTo['pay_to'][$method] : __('sms_purchases.pay_to_missing') }}</dd>
                @endforeach
            </dl>
            <form method="POST" action="{{ route('panel.featured.store') }}" class="mt-3" novalidate>
                @csrf
                <input type="hidden" name="listing" value="{{ $listing->id }}">
                <input type="hidden" name="place" value="{{ $quote['place'] }}">
                <input type="hidden" name="from" value="{{ $quote['from'] }}">
                <input type="hidden" name="days" value="{{ $quote['days'] }}">
                <input type="hidden" name="seen_paisa" value="{{ $quote['fee_paisa'] }}">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.select name="method" :label="__('invoice_payments.fields.method')" :value="$methods[0] ?? null" required :options="collect(__('invoice_payments.options.method'))->only($methods)->all()" />
                    <x-form.text name="sender_account" :label="__('invoice_payments.fields.sender_account')" required maxlength="20" :help="__('sms_payments.help.sender_account')" />
                    <x-form.text name="txn_id" :label="__('invoice_payments.fields.txn_id')" required maxlength="30" :help="__('sms_payments.help.txn_id')" />
                    <x-form.date name="paid_on" :label="__('invoice_payments.fields.paid_on')" :value="FeaturedListing::today()" required />
                </div>
                <button type="submit" class="btn-primary mt-4">{{ __('featured.panel.send') }}</button>
            </form>
        </section>
    @endif
</x-layouts.panel>
