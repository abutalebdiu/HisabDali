{{-- M63.04 An old phone in, another one out (/panel/used_phones/exchange), on one form. The script only shows the difference; the server reckons it. Needs what the buying form needs, and $goods. Added by hand (batch 38). --}}
<x-layouts.panel :title="__('used_phones.swap')">
    <a href="{{ route('panel.used_phones.index') }}" class="btn-link !px-0">← {{ __('used_phones.title') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('used_phones.swap') }}</h1>
    @include('used_phones::partials.ask_paper')
    <form method="POST" action="{{ route('panel.used_phones.exchange.store') }}" enctype="multipart/form-data" class="max-w-3xl" novalidate data-swap data-pays="{{ __('used_phones.form.left_customer', ['sum' => ':s']) }}" data-gets="{{ __('used_phones.form.left_shop', ['sum' => ':s']) }}">@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error mb-3">{{ $message }}</p>@enderror
        <section class="card mb-4 space-y-3"><h2 class="font-semibold">{{ __('used_phones.form.who_swap') }}</h2>@include('used_phones::partials.who', ['label' => __('used_phones.form.who_swap')])</section>
        <section class="card mb-4 space-y-3"><h2 class="font-semibold">{{ __('used_phones.form.old') }}</h2>@include('used_phones::used_phones._form', ['new' => true])
            <x-form.number name="price" :label="__('used_phones.form.value')" required /></section>
        <section class="card mb-4 space-y-3"><h2 class="font-semibold">{{ __('used_phones.form.new') }}</h2><p class="help">{{ __('used_phones.form.new_help') }}</p>
            <x-form.text name="out[number]" :label="__('used_phones.out.number')" maxlength="200" inputmode="numeric" autocomplete="off" />
            <x-form.select name="out[item_id]" :label="__('used_phones.out.item_id')" :options="$goods" />
            <div class="grid grid-cols-2 gap-3"><x-form.number name="out[price]" :label="__('used_phones.out.price')" required /><x-form.number name="out[qty]" :label="__('used_phones.out.qty')" :value="1" :decimals="0" /></div></section>
        <section class="card mb-4 space-y-3"><h2 class="font-semibold">{{ __('used_phones.form.rest') }}</h2><p class="help">{{ __('used_phones.form.rest_help') }}</p><p class="text-lg font-semibold" data-rest hidden></p>
            <div class="grid grid-cols-2 gap-3"><x-form.number name="money" :label="__('used_phones.fields.money')" /><x-form.number name="back" :label="__('used_phones.fields.back')" /></div>
            <div class="grid grid-cols-2 gap-3"><x-form.select name="account_id" :label="__('used_phones.fields.account_id')" :options="$accounts" :value="$cash" /><x-form.date name="day" :label="__('used_phones.fields.day')" :value="$today" /></div>
            @error('override_reason')<x-form.text name="override_reason" :label="__('used_phones.fields.override_reason')" maxlength="200" />@enderror</section>
        @include('used_phones::partials.papers')
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('used_phones.form.swap_save') }}</button>
    </form>
    <script>
        (() => {
            const f = document.querySelector('[data-swap]'), out = f?.querySelector('[data-rest]');
            if (!out) return;
            const n = (name) => parseFloat([...(f.elements[name]?.value || '')].map((c) => '০১২৩৪৫৬৭৮৯'.includes(c) ? '০১২৩৪৫৬৭৮৯'.indexOf(c) : c).join('').replace(/,/g, '')) || 0;
            const show = () => { const d = n('out[price]') * (n('out[qty]') || 1) - n('price'); out.hidden = !n('price') || !n('out[price]'); out.textContent = (d >= 0 ? f.dataset.pays : f.dataset.gets).replace(':s', '৳' + Math.abs(d).toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD')); };
            f.addEventListener('input', show); show();
        })();
    </script>
</x-layouts.panel>
