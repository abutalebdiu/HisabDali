{{-- M29.01 One told price: where it came from, what it was before, and what can be done with it. Needs $price, $olds, $next, $usual, $refusals, $trusted. Added by hand (batch 25). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\MarketPrices\Support\PriceUnits; use App\Support\Display; $standing = $price->replaced_at === null && $price->state !== 'refused'; $who = $refusals[$price->user_id] ?? null; @endphp
<x-layouts.admin :title="__('market_prices.one')">
    @include('market_prices::partials.nav', ['active' => 'list'])
    <h1 class="mb-4 text-xl font-semibold">{{ $price->subject->label() }}, {{ $price->market->label() }}</h1>
    <dl class="card grid max-w-3xl gap-x-6 gap-y-3 sm:grid-cols-[12rem_1fr]">
        <dt class="font-medium text-gray-600">{{ __('market_prices.fields.price') }}</dt><dd>@include('market_prices::partials.told')</dd>
        <dt class="font-medium text-gray-600">{{ __('market_prices.fields.kind') }}</dt><dd>{{ __('market_prices.kinds.'.$price->kind) }}@if ($price->grade !== ''), {{ $price->grade }}@endif</dd>
        <dt class="font-medium text-gray-600">{{ __('market_prices.fields.day') }}</dt><dd>{{ Display::date($price->day) }}</dd>
        <dt class="font-medium text-gray-600">{{ __('market_prices.fields.place') }}</dt><dd>{{ $price->market->placeLabel() }}</dd>
        <dt class="font-medium text-gray-600">{{ __('market_prices.fields.state') }}</dt><dd>@include('market_prices::partials.state')@if ($price->waits_for) <span class="text-sm text-gray-600">{{ __('market_prices.waits_for.'.$price->waits_for) }}</span>@endif</dd>
        <dt class="font-medium text-gray-600">{{ __('market_prices.fields.source') }}</dt><dd>{{ __('market_prices.sources.'.$price->source) }}</dd>
        @isset($usual[$price->getKey()])<dt class="font-medium text-gray-600">{{ __('market_prices.fields.usual') }}</dt><dd>{{ PriceUnits::range($usual[$price->getKey()], $usual[$price->getKey()], $price->unit) }}</dd>@endisset
        @if ($price->note)<dt class="font-medium text-gray-600">{{ __('market_prices.fields.note') }}</dt><dd>{{ $price->note }}</dd>@endif
        @if ($price->reason)<dt class="font-medium text-gray-600">{{ __('market_prices.fields.reason') }}</dt><dd>{{ $price->reason }}</dd>@endif
        @if ($price->isByPeople())
            @allowed('admin.market_price.approve')
                <dt class="font-medium text-gray-600">{{ __('market_prices.fields.teller') }}</dt>
                <dd>{{ $price->teller?->name ?? __('market_prices.teller_gone') }}@if ($who)<span class="block text-sm text-gray-600">{{ __('market_prices.teller_count', ['told' => Display::number($who->told), 'refused' => Display::number($who->refused)]) }}</span>@endif</dd>
            @endallowed
        @endif
    </dl>
    @if ($next)<p class="mt-3 text-sm">{{ __('market_prices.replaced_by') }} <a href="{{ route('admin.market_prices.show', $next) }}" class="btn-link">{{ PriceUnits::range($next->low_milli, $next->high_milli, $next->unit) }}</a></p>@endif
    @if ($olds->isNotEmpty())
        <section class="mt-4 max-w-3xl"><h2 class="font-semibold">{{ __('market_prices.before') }}</h2>
            <ul class="mt-1 space-y-1 text-sm">@foreach ($olds as $old)<li><a href="{{ route('admin.market_prices.show', $old) }}" class="btn-link">{{ PriceUnits::range($old->low_milli, $old->high_milli, $old->unit) }}</a> ({{ __('market_prices.sources.'.$old->source) }})</li>@endforeach</ul></section>
    @endif

    @if ($standing)
        <div class="mt-6 grid max-w-3xl gap-4 sm:grid-cols-2">
            @allowed('admin.market_price.approve')
                <section class="card">
                    <h2 class="font-semibold">{{ __('market_prices.decide') }}</h2>
                    @if ($price->state !== 'checked')<form method="POST" action="{{ route('admin.market_prices.approve', $price) }}" class="mt-3">@csrf<button type="submit" class="btn-primary">{{ __('market_prices.actions.approve') }}</button></form>@endif
                    <form method="POST" action="{{ route('admin.market_prices.refuse', $price) }}" class="mt-3" novalidate>
                        @csrf
                        <label for="refuse_reason" class="label">{{ __('market_prices.fields.reason') }}</label>
                        <input type="text" id="refuse_reason" name="reason" maxlength="300" class="input">
                        <p class="help">{{ __('market_prices.reason_help') }}</p>
                        <button type="submit" class="btn-danger mt-3">{{ __('market_prices.actions.refuse_one') }}</button>
                    </form>
                    @if ($price->isByPeople() && $price->teller)
                        <form method="POST" action="{{ route('admin.market_prices.trust', $price) }}" class="mt-4 border-t border-gray-100 pt-3">
                            @csrf
                            <input type="hidden" name="on" value="{{ $trusted ? 0 : 1 }}">
                            <p class="text-sm text-gray-600">{{ __('market_prices.trust.'.($trusted ? 'is' : 'text')) }}</p>
                            <button type="submit" class="btn-secondary mt-2">{{ __('market_prices.trust.'.($trusted ? 'stop' : 'make')) }}</button>
                        </form>
                    @endif
                </section>
            @endallowed
            @allowed('admin.market_price.update')
                <form method="POST" action="{{ route('admin.market_prices.correct', $price) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('market_prices.correct.title') }}</h2>
                    <p class="text-sm text-gray-600">{{ __('market_prices.correct.text') }}</p>
                    <div class="grid grid-cols-2 gap-3">
                        <x-form.number name="low" :label="__('market_prices.fields.low')" :value="Money::toTaka($price->told_low_paisa)" required />
                        <x-form.number name="high" :label="__('market_prices.fields.high')" :value="Money::toTaka($price->told_high_paisa)" />
                    </div>
                    <x-form.select name="unit" :label="__('market_prices.fields.unit')" :value="$price->unit" :options="collect($price->subject->units())->mapWithKeys(fn ($u) => [$u => PriceUnits::label($u)])->all()" required />
                    <x-form.text name="reason" :label="__('market_prices.fields.why')" required maxlength="300" />
                    <button type="submit" class="btn-primary">{{ __('market_prices.correct.save') }}</button>
                </form>
            @endallowed
        </div>
    @endif
</x-layouts.admin>
