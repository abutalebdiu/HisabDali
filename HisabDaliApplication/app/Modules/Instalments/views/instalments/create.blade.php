{{--
    M13.10 A new purchase in instalments (/panel/instalments/create): the thing
    and the seller, the price, the terms; then the sums are shown, with how much
    more it costs than the cash price, and only then it can be saved. Works
    without javascript; the script only hides what is not needed. Added by hand
    (batch 21).
--}}
@php
    use App\Modules\Instalments\Support\InstalmentSettings;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $quote = session('quote');
    $mode = old('asset_mode', $assets === [] && $types !== [] ? 'new' : 'have');
    $day = fn (string $d) => Display::date(\Carbon\CarbonImmutable::parse($d));
@endphp
<x-layouts.panel :title="__('instalments.new')">
    <a href="{{ route('panel.instalments.index') }}" class="btn-link !px-0">← {{ __('instalments.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('instalments.new') }}</h1>

    <form method="POST" action="{{ route('panel.instalments.store') }}" class="max-w-3xl space-y-4" id="instalment-form" novalidate>
        @csrf
        <input type="hidden" name="key" value="{{ old('key', (string) \Illuminate\Support\Str::uuid7()) }}">

        @if ($quote)
            @php $first = $quote['rows'][0]; $last = end($quote['rows']); $opening = (bool) old('is_opening'); @endphp
            <section class="card border-2 !border-emerald-300" id="quote" aria-labelledby="quote-title">
                <h2 id="quote-title" class="font-semibold">{{ __('instalments.quote.title') }}</h2>
                <p @class(['mt-2 rounded-lg px-3 py-2 text-sm font-medium', 'bg-amber-50 text-amber-900' => $quote['over'] > 0, 'bg-emerald-50 text-emerald-800' => $quote['over'] === 0])>{{ $quote['over'] > 0 ? __('instalments.quote.over', ['amount' => Money::show($quote['over']), 'percent' => Display::number($quote['percent'])]) : __('instalments.quote.none') }}</p>
                <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    <div><dt class="text-gray-500">{{ __($opening ? 'instalments.quote.price_opening' : 'instalments.quote.price') }}</dt><dd class="font-medium">{{ Money::show($quote['whole'] - $quote['charge']) }}</dd></div>
                    @unless ($opening)<div><dt class="text-gray-500">{{ __('instalments.quote.down') }}</dt><dd class="font-medium">{{ Money::show($quote['whole'] - $quote['total']) }}</dd></div>@endunless
                    <div><dt class="text-gray-500">{{ __('instalments.quote.charge') }}</dt><dd class="font-medium">{{ Money::show($quote['charge']) }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('instalments.quote.whole') }}</dt><dd class="font-semibold">{{ Money::show($quote['whole']) }}</dd></div>
                    <div class="col-span-2 sm:col-span-4"><dt class="text-gray-500">{{ __('instalments.quote.financed') }}: {{ Money::show($quote['total']) }}</dt>
                        <dd class="font-medium">{{ __('instalments.quote.each', ['count' => Display::number(count($quote['rows'])), 'each' => Money::show($first['amount'])]) }}@if ($last['amount'] !== $first['amount']), {{ __('instalments.quote.last', ['last' => Money::show($last['amount'])]) }}@endif. {{ __('instalments.quote.from_to', ['from' => $day($first['due_on']), 'to' => $day($last['due_on'])]) }}</dd></div>
                </dl>
                <input type="hidden" name="seen" value="{{ $quote['sign'] }}">
                <div class="mt-4 flex flex-wrap gap-2"><button type="submit" name="step" value="save" class="btn-primary">{{ __('instalments.quote.save') }}</button><button type="submit" name="step" value="look" class="btn-secondary">{{ __('instalments.quote.again') }}</button></div>
                <p class="help">{{ __('instalments.quote.changed') }}</p>
            </section>
        @endif

        <section class="card space-y-4" aria-labelledby="thing-title">
            <h2 id="thing-title" class="font-semibold">{{ __('instalments.sections.thing') }}</h2>
            <fieldset><legend class="label">{{ __('instalments.fields.asset_mode') }}</legend>
                <div class="flex flex-wrap gap-4 text-sm">
                    @foreach (['have', 'new'] as $m)@if ($m === 'have' || $types !== [])<label class="flex items-center gap-2"><input type="radio" name="asset_mode" value="{{ $m }}" @checked($mode === $m) class="text-emerald-600"> {{ __('instalments.modes.'.$m) }}</label>@endif @endforeach
                </div></fieldset>
            <div data-mode="have"><x-form.select name="asset_id" :label="__('instalments.fields.asset_id')" :options="$assets" :value="$assetId" :help="__('instalments.help.plot')" /></div>
            @if ($types !== [])
                <div data-mode="new" class="grid gap-4 sm:grid-cols-2">
                    <x-form.select name="asset_type" :label="__('instalments.fields.asset_type')" :options="$types" />
                    <x-form.text name="asset_name" :label="__('instalments.fields.asset_name')" maxlength="100" :help="__('instalments.help.new_asset')" />
                </div>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <div><x-form.select name="party_id" :label="__('instalments.fields.party_id')" :options="$parties" :value="$partyId" :help="__('instalments.help.party')" required />
                    @allowed('core.party.party.create')<a href="{{ route('panel.parties.create', ['role' => 'supplier']) }}" class="btn-link !px-0 text-sm" target="_blank" rel="noopener">{{ __('instalments.new_party') }}</a>@endallowed</div>
                <x-form.date name="bought_on" :label="__('instalments.fields.bought_on')" :value="$today" :max="$today" required />
            </div>
            @if ($mayOpen)
                <div class="grid gap-4 rounded-xl bg-gray-50 p-3 sm:grid-cols-2">
                    <x-form.checkbox name="is_opening" :label="__('instalments.fields.is_opening')" :help="__('instalments.help.opening')" />
                    <div data-opening="yes"><x-form.date name="opening_on" :label="__('instalments.fields.opening_on')" :value="$today" :max="$today" /></div>
                </div>
            @endif
        </section>

        <section class="card space-y-4" aria-labelledby="money-title">
            <h2 id="money-title" class="font-semibold">{{ __('instalments.sections.money') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number name="price" :label="__('instalments.fields.price').($mayOpen ? ' / '.__('instalments.fields.price_opening') : '')" required />
                <div data-opening="no"><x-form.number name="down" :label="__('instalments.fields.down')" :help="__('instalments.help.down')" /></div>
                <div data-opening="no"><x-form.select name="pay_account_id" :label="__('instalments.fields.pay_account_id')" :options="$accounts" :value="$defaultAccount" /></div>
                <div data-opening="no">@include('funds::partials.pick')</div>
                @if (count($assetAccounts) > 1)<div data-opening="no"><x-form.select name="account_id" :label="__('instalments.fields.account_id')" :options="$assetAccounts" :help="__('instalments.help.account_id')" /></div>@endif
            </div>
        </section>

        <section class="card space-y-4" aria-labelledby="terms-title">
            <h2 id="terms-title" class="font-semibold">{{ __('instalments.sections.terms') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number name="charge" :label="__('instalments.fields.charge')" :help="__('instalments.help.charge')" />
                <x-form.number name="instalment" :label="__('instalments.fields.instalment')" :help="__('instalments.help.instalment')" />
                <x-form.number name="count" :label="__('instalments.fields.count')" :value="InstalmentSettings::get('default_count')" :decimals="0" required />
                <x-form.date name="first_due_on" :label="__('instalments.fields.first_due_on')" :value="\Carbon\CarbonImmutable::parse($today)->addMonthNoOverflow()->toDateString()" required />
                <x-form.select name="freq" :label="__('instalments.fields.freq')" :options="__('instalments.freqs')" value="monthly" required />
                <x-form.number name="every" :label="__('instalments.fields.every')" value="1" :decimals="0" :help="__('instalments.help.every')" />
                <x-form.number name="remind_before_days" :label="__('instalments.fields.remind_before_days')" :value="InstalmentSettings::get('default_remind_before_days')" :decimals="0" />
            </div>
            <x-form.textarea name="notes" :label="__('instalments.fields.notes')" maxlength="500" />
            <button type="submit" name="step" value="look" @class(['btn-primary' => ! $quote, 'btn-secondary' => $quote])>{{ __($quote ? 'instalments.quote.again' : 'instalments.quote.button') }}</button>
        </section>
    </form>

    <script>
        (function () {
            const form = document.getElementById('instalment-form');
            const opening = form.querySelector('[name="is_opening"]');
            const sync = () => {
                const mode = form.querySelector('[name="asset_mode"]:checked');
                form.querySelectorAll('[data-mode]').forEach(el => { el.hidden = !!mode && el.dataset.mode !== mode.value; });
                form.querySelectorAll('[data-opening]').forEach(el => { el.hidden = (el.dataset.opening === 'yes') !== !!(opening && opening.checked); });
            };
            form.addEventListener('change', sync);
            sync();
        })();
    </script>
</x-layouts.panel>
