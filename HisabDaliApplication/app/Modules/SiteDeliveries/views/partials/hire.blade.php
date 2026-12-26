{{-- M64.03 Who pays the hire, and how much; the script shows what belongs to the choice. Needs $accounts, $cash, $parties, $mayParty. Added by hand (batch 38). --}}
@php $bearers = array_diff_key((array) __('site_deliveries.bearers'), \App\Support\Access\Access::allows('core.sales.sale.create') ? [] : ['bill' => 1]); @endphp
<div class="space-y-3" data-hire>
    @include('dairy_cows::partials.radios', ['name' => 'hire_by', 'label' => __('site_deliveries.fields.hire_by'), 'options' => $bearers, 'value' => null])
    <div class="grid gap-3 sm:grid-cols-2">
        <div data-of="bill"><x-form.number name="charge" :label="__('site_deliveries.fields.charge')" :decimals="2" :help="__('site_deliveries.help.charge')" /></div>
        <div data-of="shop bill customer"><x-form.number name="hire" :label="__('site_deliveries.fields.hire')" :decimals="2" :help="__('site_deliveries.help.hire')" /></div>
    </div>
    <div class="space-y-3" data-of="shop bill">
        @include('dairy_cows::partials.radios', ['name' => 'hire_pay', 'label' => __('site_deliveries.fields.hire_pay'), 'options' => (array) __('site_deliveries.pays'), 'value' => 'now'])
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.select name="hire_account_id" :label="__('site_deliveries.fields.hire_account_id')" :options="$accounts" :value="$cash" />
            @if ($parties !== [])<x-form.select name="hire_party_id" :label="__('site_deliveries.fields.hire_party_id')" :options="$parties" />@endif
            @if ($mayParty)<x-form.text name="hire_party_name" :label="__('site_deliveries.fields.hire_party_name')" maxlength="100" />@endif
        </div>
    </div>
    <p class="help !mt-0" data-of="customer">{{ __('site_deliveries.help.hire_customer') }}</p>
    @foreach (['over' => __('site_credits.sale.over'), 'override_reason' => __('site_credits.give.fields.override_reason')] as $name => $label)@if ($errors->has($name) || old($name))<x-form.text :name="$name" :label="$label" maxlength="200" />@endif @endforeach
</div>
<script>
    (() => {
        const box = document.currentScript.previousElementSibling;
        const show = () => { const by = box.querySelector('[name=hire_by]:checked')?.value || ''; box.querySelectorAll('[data-of]').forEach((d) => d.classList.toggle('hidden', !d.dataset.of.split(' ').includes(by) && !d.querySelector('.error'))); };
        box.addEventListener('change', show); show();
    })();
</script>
