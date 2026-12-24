{{--
    M33.05 Put the cost of an asset in the books and say how it wears. All
    boxes work without javascript; the script only hides what is not needed.
    Needs $asset, $there, $never, $accounts, $account, $untagged, $proposal,
    $money, $parties, $settings. Added by hand (batch 25).
--}}
@php
    use App\Modules\Depreciation\Models\AssetBook; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; use Illuminate\Support\Str;
    $tagged = $there['cost'] > 0;
    $wayNow = old('way', $untagged !== [] ? AssetBook::UNTAGGED : AssetBook::BEFORE);
    $boughtNow = $asset->purchase_date?->toDateString();
@endphp
<x-layouts.panel :title="__('depreciation.create.title', ['name' => $asset->name])">
    <a href="{{ route('panel.depreciation.index') }}" class="btn-link !px-0">← {{ __('depreciation.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('depreciation.create.title', ['name' => $asset->label()]) }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('depreciation.create.intro') }}</p>
    <form method="POST" action="{{ route('panel.depreciation.books.store', $asset) }}" class="max-w-3xl space-y-4" novalidate id="book-form">
        @csrf <input type="hidden" name="form_key" value="{{ old('form_key') ?? Str::uuid() }}">
        <section class="card space-y-4" aria-labelledby="cost-title">
            <h2 id="cost-title" class="font-semibold">{{ __('depreciation.create.cost_title') }}</h2>
            @if ($tagged)
                <p class="text-sm">{{ __('depreciation.create.tagged', ['amount' => Money::show($there['cost'])]) }}</p>
            @else
                <fieldset><legend class="label">{{ __('depreciation.fields.way') }}</legend>
                    <div class="space-y-2 text-sm">@foreach ([AssetBook::BEFORE, AssetBook::NOW, AssetBook::UNTAGGED] as $way)<label class="flex items-start gap-2"><input type="radio" name="way" value="{{ $way }}" class="mt-1" @checked($wayNow === $way)><span><span class="font-medium">{{ __('depreciation.ways.'.$way) }}</span><span class="block text-xs text-gray-600">{{ __('depreciation.way_help.'.$way) }}</span></span></label>@endforeach</div>
                    @foreach ($untagged as $name => $paisa)<p class="help">{{ __('depreciation.create.untagged', ['account' => $name, 'amount' => Money::show($paisa)]) }}</p>@endforeach
                </fieldset>
                <x-form.number name="cost" :label="__('depreciation.fields.cost')" :value="$asset->purchase_cost_paisa === null ? null : Money::toTaka($asset->purchase_cost_paisa)" required />
            @endif
            @error('way')<p class="error">{{ $message }}</p>@enderror
            @error('asset')<p class="error">{{ $message }}</p>@enderror
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.date name="bought_on" :label="__('depreciation.fields.bought_on')" :value="$boughtNow" required />
                <x-form.date name="used_from" :label="__('depreciation.fields.used_from')" :value="$boughtNow" :help="__('depreciation.help.used_from')" />
            </div>
            @unless ($tagged)
                @if (count($accounts) > 1)<x-form.select name="account_id" :label="__('depreciation.fields.account_id')" :options="$accounts" :value="$account" />@endif
                <div class="grid gap-4 rounded-lg bg-gray-50 p-3 sm:grid-cols-3" data-show-for="now">
                    <x-form.number name="paid" :label="__('depreciation.fields.paid')" :help="__('depreciation.help.paid')" />
                    <x-form.select name="payment_account_id" :label="__('depreciation.fields.payment_account_id')" :options="$money" :value="array_key_first($money)" />
                    @include('funds::partials.pick')
                    <x-form.select name="party_id" :label="__('depreciation.fields.seller')" :options="$parties" :help="__('depreciation.help.seller')" />
                </div>
            @endunless
            @error('not_price')<div class="rounded-lg bg-amber-50 px-3 py-2 text-sm"><p class="error">{{ $message }}</p><label class="mt-2 flex items-start gap-2"><input type="checkbox" name="not_price" value="1" class="mt-1"><span>{{ __('depreciation.create.not_price') }}</span></label></div>@enderror
        </section>
        <section class="card space-y-4" aria-labelledby="rule-title">
            <h2 id="rule-title" class="font-semibold">{{ __('depreciation.create.rule_title') }}</h2>
            @include('depreciation::partials.rule_fields', ['term' => null])
        </section>
        @unless ($never)
            <section class="card space-y-3" aria-labelledby="older-title" data-hide-for="none">
                <h2 id="older-title" class="font-semibold">{{ __('depreciation.create.older_title') }}</h2>
                <p class="text-sm text-gray-600">{{ __('depreciation.create.older_help', ['date' => Display::date(CarbonImmutable::parse($settings['start_on']))]) }}</p>
                <x-form.number name="opening" :label="__('depreciation.fields.opening')" :help="__('depreciation.help.opening')" />
            </section>
        @endunless
        <x-form.text name="note" :label="__('depreciation.fields.note')" maxlength="200" />
        <button type="submit" class="btn-primary">{{ __('depreciation.create.look') }}</button>
    </form>
    @include('depreciation::partials.hide')
</x-layouts.panel>
