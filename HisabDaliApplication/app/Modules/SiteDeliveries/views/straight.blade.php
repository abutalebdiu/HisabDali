{{-- M64.03 Straight from the company to the site: bought, sold and sent in one form. Needs $sites, $site, $choices, $lines, $suppliers and forms(). Written by hand (batch 38). --}}
<x-layouts.panel :title="__('site_deliveries.straight.title')">
    <a href="{{ route('panel.site_deliveries.index') }}" class="btn-link !px-0">← {{ __('site_deliveries.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('site_deliveries.straight.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('site_deliveries.straight.help') }}</p>
    @if ($sites === [] || $choices === [])
        <p class="card max-w-2xl text-gray-600">{{ __($sites === [] ? 'site_deliveries.straight.no_sites' : 'site_credits.give.no_goods') }}</p>
    @else
        <form method="POST" action="{{ route('panel.site_deliveries.straight.store') }}" class="max-w-3xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
            <section class="card"><x-form.select name="site_id" :label="__('site_deliveries.fields.site_id')" :options="$sites" :value="$site" required /></section>
            @include('site_credits::partials.lines', ['buying' => true])
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('site_deliveries.straight.bought') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-form.select name="supplier_id" :label="__('site_deliveries.fields.supplier_id')" :options="$suppliers" />
                    @if ($mayParty)<x-form.text name="supplier_name" :label="__('site_deliveries.fields.supplier_name')" maxlength="100" />@endif
                    <x-form.text name="memo_no" :label="__('site_deliveries.fields.memo_no')" maxlength="40" />
                </div>
                @include('dairy_cows::partials.radios', ['name' => 'bought_pay', 'label' => __('site_deliveries.fields.bought_pay'), 'options' => (array) __('site_deliveries.bought_pays'), 'value' => 'none', 'required' => true])
                <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="bought_paid" :label="__('site_deliveries.fields.bought_paid')" :decimals="2" /><x-form.select name="bought_account_id" :label="__('site_deliveries.fields.bought_account_id')" :options="$accounts" :value="$cash" /></div>
            </section>
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('site_deliveries.straight.sold') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="paid" :label="__('site_deliveries.fields.paid')" :decimals="2" /><x-form.select name="payment_account_id" :label="__('site_deliveries.fields.payment_account_id')" :options="$accounts" :value="$cash" /></div>
                @if (! $mayHire)@foreach (['over' => __('site_credits.sale.over'), 'override_reason' => __('site_credits.give.fields.override_reason')] as $name => $label)@if ($errors->has($name) || old($name))<x-form.text :name="$name" :label="$label" maxlength="200" />@endif @endforeach @endif
            </section>
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('site_deliveries.create.vehicle') }}</h2>@include('site_deliveries::partials.vehicle', ['plan' => false])</section>
            @if ($mayHire)<section class="card space-y-3"><h2 class="font-semibold">{{ __('site_deliveries.create.hire') }}</h2>@include('site_deliveries::partials.hire')</section>@endif
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
