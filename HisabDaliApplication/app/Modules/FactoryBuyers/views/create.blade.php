{{-- M70.05 A new order: who, when, what, money. Works without javascript; the script shows the total. Needs $shown, $others, $rates, $have, $parties, $party, $mayParty, $mayTake, $accounts, $cash, $limit, $today, $formKey. Written by hand (batch 42). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\FactoryBuyers\Support\BuyerGoods; use App\Modules\FactoryBuyers\Support\BuyerSettings; use App\Modules\SchoolOrders\Support\Goods; use App\Support\Display; @endphp
<x-layouts.panel :title="__('factory_buyers.add')">
    <a href="{{ route('panel.factory_buyers.index') }}" class="btn-link !px-0">← {{ __('factory_buyers.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('factory_buyers.add') }}</h1>
    @if ($shown->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ __('factory_buyers.no_goods') }} @allowed('core.inventory.item.view')<a href="{{ route('panel.factory_goods.index') }}" class="text-emerald-700 underline">{{ __('factory_buyers.to_goods') }}</a>@endallowed</p>
    @else
    <form method="POST" action="{{ route('panel.factory_buyers.store') }}" class="max-w-2xl space-y-4" novalidate data-order>@csrf
        <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
        @foreach (['form', 'items', 'bill_discount_value', 'order'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
        <section class="card space-y-3"><h2 class="font-semibold">{{ __('factory_buyers.parts.who') }}</h2>
            @if ($parties !== [] || ! $mayParty)<x-form.select name="party_id" :label="__('factory_buyers.fields.party_id')" :options="$parties" :value="$party" />@else @error('party_id')<p class="error">{{ $message }}</p>@enderror @endif
            @if ($mayParty)<div class="grid gap-3 sm:grid-cols-2"><x-form.text name="party_name" :label="__('factory_buyers.fields.party_name')" maxlength="100" autocomplete="off" /><x-form.mobile name="party_mobile" :label="__('factory_buyers.fields.party_mobile')" /></div>@endif
        </section>
        <section class="card space-y-3"><h2 class="font-semibold">{{ __('factory_buyers.parts.when') }}</h2>@include('factory_buyers::partials.order_fields')</section>
        <section class="card"><h2 class="font-semibold">{{ __('factory_buyers.parts.goods') }}</h2><p class="text-xs text-gray-600">{{ __('factory_buyers.help.goods') }}</p>
            @error('lines')<p class="error">{{ $message }}</p>@enderror
            @foreach ($shown as $id => $item)<div class="grid grid-cols-6 items-start gap-2 border-t border-gray-100 py-2" data-line><p class="col-span-6 text-sm sm:col-span-2 sm:pt-2"><span class="font-medium">{{ $item->name }}</span> <span class="text-xs text-gray-600">{{ __('factory_buyers.have', ['n' => Fmt::qty($have[$id] ?? 0, $item->unitSymbol())]) }}</span></p>
                <div class="col-span-3 sm:col-span-2"><x-form.number :name="'goods['.$id.'][qty]'" :placeholder="$item->unitSymbol()" :aria-label="$item->name.': '.__('factory_buyers.fields.qty')" :decimals="3" class="!py-3 text-lg" data-qty /></div><div class="col-span-3 sm:col-span-2"><x-form.number :name="'goods['.$id.'][rate]'" :placeholder="__('factory_buyers.fields.rate')" :aria-label="$item->name.': '.__('factory_buyers.fields.rate')" :value="Goods::taka($rates[$id] ?? null)" :decimals="2" class="!py-3" data-rate /></div></div>@endforeach
            @if ($others->isNotEmpty())<details class="border-t border-gray-100 pt-2" @if (old('more')) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('factory_buyers.more') }}</summary>
                @for ($i = 0; $i < (int) BuyerSettings::get('free_rows'); $i++)<div class="mt-2 grid grid-cols-2 gap-2" data-line><div class="col-span-2"><x-form.select :name="'more['.$i.'][item]'" :label="__('factory_buyers.fields.good')" :options="BuyerGoods::names($others)" /></div><x-form.number :name="'more['.$i.'][qty]'" :label="__('factory_buyers.fields.qty')" :decimals="3" data-qty /><x-form.number :name="'more['.$i.'][rate]'" :label="__('factory_buyers.fields.rate')" :decimals="2" data-rate /></div>@endfor</details>@endif
        </section>
        <section class="card space-y-3"><h2 class="font-semibold">{{ __('factory_buyers.parts.money') }}</h2>
            <div class="grid grid-cols-2 gap-3"><x-form.number name="discount_value" :label="__('factory_buyers.fields.discount_value')" :decimals="2" :help="$limit === null ? null : __('factory_buyers.help.limit', ['n' => Display::number($limit)])" /><x-form.select name="discount_type" :label="__('factory_buyers.fields.discount_type')" :options="(array) __('factory_buyers.options.discount_type')" value="percent" required /></div>
            <p class="hidden text-xl font-semibold" data-total data-word="{{ __('factory_buyers.total') }}" aria-live="polite"></p>
            @if ($mayTake)@include('factory_buyers::partials.money', ['label' => __('factory_buyers.fields.advance')])@endif
            <x-form.text name="note" :label="__('factory_buyers.fields.note')" maxlength="300" :help="__('factory_buyers.help.note')" />
        </section>
        <button type="submit" class="btn-primary w-full justify-center !py-3 sm:w-auto">{{ __('factory_buyers.save') }}</button>
    </form>
    <script>
        (() => {
            const box = document.querySelector('[data-order]'), out = box.querySelector('[data-total]'), lines = [...box.querySelectorAll('[data-line]')];
            const n = (i) => parseFloat((i?.value || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
            const show = () => {
                const goods = lines.reduce((s, l) => s + Math.round(n(l.querySelector('[data-qty]')) * n(l.querySelector('[data-rate]')) * 100) / 100, 0), off = n(box.querySelector('[name=discount_value]'));
                const sum = Math.max(0, goods - (box.querySelector('[name=discount_type]').value === 'amount' ? off : goods * off / 100));
                out.classList.toggle('hidden', goods <= 0);
                out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
            };
            box.addEventListener('input', show); show();
        })();
    </script>
    @endif
</x-layouts.panel>
