{{-- M72.04 One truck of bricks on one page. Works without javascript; the script shows the sum. Needs $classes, $stores, $store, $accounts, $account, $today, $ahead, $parties, $mayParty, $formKey. Added by hand (batch 43). --}}
@php use App\Modules\BrickSales\Support\BrickSales; use App\Modules\BuildGoods\Support\BuildUnits; use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('brick_sales.new')">
    <a href="{{ route('panel.brick_sales.index') }}" class="btn-link !px-0">← {{ __('brick_sales.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('brick_sales.new') }}</h1>
    @if ($classes->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('brick_goods.none.classes') }} <a class="underline" href="{{ route('panel.brick_goods.index') }}">{{ __('brick_goods.title') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.brick_sales.store') }}" class="max-w-2xl space-y-4" novalidate data-sale>@csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            <section class="card space-y-3">
                @include('dairy_cows::partials.radios', ['name' => 'unit', 'label' => __('brick_sales.fields.unit'), 'options' => (array) __('brick_sales.units'), 'value' => 'piece', 'required' => true])
                @error('rows')<p class="error" role="alert">{{ $message }}</p>@enderror
                @foreach ($classes as $id => $class)
                    <div data-row class="border-t border-gray-100 pt-3"><p class="font-medium">{{ $class->label() }} <span class="text-sm font-normal text-gray-600">{{ __('brick_sales.in_stock', ['n' => BuildUnits::spoken($class->item, $class->item->stockQty())]) }}</span></p>
                        <div class="mt-1 grid grid-cols-2 gap-3"><x-form.number :name="'rows['.$id.'][qty]'" :label="__('brick_sales.fields.qty')" :decimals="3" class="!py-3 text-lg font-semibold" /><x-form.number :name="'rows['.$id.'][rate]'" :label="__('brick_sales.fields.rate')" :value="$class->rate() === null ? null : Money::toTaka($class->rate())" :decimals="2" class="!py-3 text-lg" /></div></div>
                @endforeach
                @if (count($stores) > 1)<x-form.select name="store" :label="__('brick_sales.fields.store')" :options="$stores" :value="$store" />@endif
            </section>
            <section class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="party_id" :label="__('brick_sales.fields.party_id')" :options="$parties" :help="__('brick_sales.help.party_id')" />
                @if ($mayParty)<details class="self-end" @if ($errors->hasAny(['new_party_name', 'new_party_mobile']) || old('new_party_name')) open @endif><summary class="cursor-pointer py-3 text-emerald-700">{{ __('brick_sales.new_buyer') }}</summary><div class="space-y-3"><x-form.text name="new_party_name" :label="__('brick_sales.fields.new_party_name')" maxlength="100" /><x-form.mobile name="new_party_mobile" :label="__('brick_sales.fields.new_party_mobile')" /></div></details>@endif
                @if ($ahead !== [])<div class="sm:col-span-2"><x-form.checkbox name="use_advance" :label="__('brick_sales.fields.use_advance')" :checked="true" :help="__('brick_sales.help.use_advance')" /></div>@endif
                <x-form.date name="day" :label="__('brick_sales.fields.day')" :value="$today" :max="$today" required />
            </section>
            <section class="card grid gap-3 sm:grid-cols-2">
                <x-form.text name="truck" :label="__('brick_sales.fields.truck')" maxlength="40" />
                <x-form.text name="driver" :label="__('brick_sales.fields.driver')" maxlength="80" :help="__('brick_sales.help.driver')" />
                <div class="sm:col-span-2"><x-form.text name="place" :label="__('brick_sales.fields.place')" maxlength="200" /></div>
                <x-form.number name="hire" :label="__('brick_sales.fields.hire')" :decimals="2" :help="__('brick_sales.help.hire')" />
                <x-form.number name="discount" :label="__('brick_sales.fields.discount')" :decimals="2" />
            </section>
            <section class="card space-y-3">
                <p class="hidden text-xl font-semibold" data-total data-word="{{ __('brick_sales.total') }}" aria-live="polite"></p>
                @include('dairy_cows::partials.radios', ['name' => 'pay', 'label' => __('brick_sales.fields.pay'), 'options' => (array) __('brick_sales.pays'), 'value' => BrickSales::PAY[0], 'required' => true])
                <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="paid" :label="__('brick_sales.fields.paid')" :decimals="2" :help="__('brick_sales.help.paid')" /><x-form.select name="account_id" :label="__('brick_sales.fields.account_id')" :options="$accounts" :value="$account" /></div>
                <x-form.text name="words" :label="__('brick_sales.fields.words')" maxlength="200" />
                @include('parties::partials.credit_override')
            </section>
            <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('brick_sales.save') }}</button>
            <p class="help">{{ __('brick_sales.help.one') }}</p>
        </form>
        <script>
            (() => {
                const form = document.querySelector('[data-sale]'), out = form.querySelector('[data-total]');
                const n = (i) => parseFloat((i?.value || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
                const show = () => {
                    const each = form.querySelector('[name=unit]:checked')?.value === 'thousand' ? 1 : 0.001;
                    let sum = n(form.querySelector('[name=hire]')) - n(form.querySelector('[name=discount]'));
                    form.querySelectorAll('[data-row]').forEach((row) => { const [qty, rate] = [...row.querySelectorAll('input')].map(n); sum += Math.round(qty * each * rate * 100) / 100; });
                    out.classList.toggle('hidden', sum <= 0);
                    out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
                };
                form.addEventListener('input', show); form.addEventListener('change', show); show();
            })();
        </script>
    @endif
</x-layouts.panel>
