{{-- M47.03 A wallet is written down or changed. Needs $wallet (or null), $names, $currencies, $today, $key. Added by hand (batch 29). --}}
@php use App\Modules\FreeMoney\Models\FreeWallet; use App\Modules\FreeProjects\Support\Fx; $title = __('free_money.form.'.($wallet ? 'edit' : 'new')); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $wallet ? route('panel.free_wallets.show', $wallet) : route('panel.free_wallets.index') }}" class="btn-link !px-0">← {{ $wallet ? $wallet->label() : __('free_money.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $wallet ? route('panel.free_wallets.update', $wallet) : route('panel.free_wallets.store') }}" class="max-w-2xl space-y-4" novalidate>@csrf @if ($wallet)@method('PUT')@else<input type="hidden" name="form_key" value="{{ $key }}">@endif
        @foreach (['form', 'form_key'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card grid gap-3 sm:grid-cols-2">
            <x-form.text name="name" :label="__('free_money.fields.name')" :value="$wallet?->name" :help="__('free_money.form.no_keys')" maxlength="60" list="wallet_names" required />
            <datalist id="wallet_names">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
            <div><label for="kind" class="label">{{ __('free_money.fields.kind') }}</label><select id="kind" name="kind" class="input">@foreach (FreeWallet::KINDS as $kind)<option value="{{ $kind }}" @selected(old('kind', $wallet?->kind ?? FreeWallet::MARKETPLACE) === $kind)>{{ __('free_money.kinds.'.$kind) }}</option>@endforeach</select>@error('kind')<p class="error">{{ $message }}</p>@enderror</div>
            @if (! $wallet)<div><label for="currency" class="label">{{ __('free_money.fields.currency') }}</label><select id="currency" name="currency" class="input">@foreach ($currencies as $code => $name)<option value="{{ $code }}" @selected(old('currency', 'USD') === $code)>{{ $name }}</option>@endforeach</select><p class="help">{{ __('free_money.form.currency_help') }}</p>@error('currency')<p class="error">{{ $message }}</p>@enderror</div>@endif
            <x-form.number name="usual_fee" :label="__('free_money.fields.usual_fee')" :value="$wallet?->usualFee()" :help="__('free_money.form.usual_fee_help')" />
            <x-form.text name="note" :label="__('free_money.fields.note')" :value="$wallet?->note" maxlength="200" />
        </section>
        @if (! $wallet)
            <section class="card"><h2 class="font-semibold">{{ __('free_money.form.opening') }}</h2><p class="help">{{ __('free_money.form.opening_help') }}</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-3"><x-form.number name="opening" :label="__('free_money.fields.opening')" /><x-form.number name="opening_rate" :label="__('free_money.fields.opening_rate')" :decimals="4" /><x-form.date name="opening_day" :label="__('free_money.fields.opening_day')" :value="$today" :max="$today" /></div></section>
        @endif
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
