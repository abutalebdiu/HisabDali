{{-- M64 Lines of goods with their unit; the script fills the usual price and shows the sum. Needs $choices, $lines; $buying (a buying price too; else none is in the page). Added by hand (batch 38). --}}
@php $options = array_map(fn ($c) => $c['name'], $choices); $buying ??= false; @endphp
<section class="card space-y-4" data-goods>
    <h2 class="font-semibold">{{ __('site_credits.give.goods') }}</h2>
    @error('lines')<p class="error">{{ $message }}</p>@enderror
    @for ($i = 0; $i < $lines; $i++)
        <div @class(['grid grid-cols-2 gap-2 border-b border-gray-100 pb-3', 'sm:grid-cols-5' => $buying, 'sm:grid-cols-4' => ! $buying]) data-line>
            <div class="col-span-2"><x-form.select :name="'lines['.$i.'][what]'" :label="__('site_credits.give.fields.what')" :options="$options" /></div>
            <x-form.number :name="'lines['.$i.'][qty]'" :label="__('site_credits.give.fields.qty')" :decimals="3" data-qty />
            @if ($buying)<x-form.number :name="'lines['.$i.'][buy]'" :label="__('site_credits.give.fields.buy')" :decimals="2" data-buy />@endif
            <x-form.number :name="'lines['.$i.'][rate]'" :label="__('site_credits.give.fields.rate')" :decimals="2" data-rate />
        </div>
    @endfor
    <p class="text-xs text-gray-600">{{ __('site_credits.give.usual') }}</p>
    <p class="hidden text-lg font-semibold" data-total data-word="{{ __('site_credits.give.total') }}" aria-live="polite"></p>
    @foreach (['items', 'payments', 'party_id'] as $field)@if ($errors->has($field))<p class="error">{{ $errors->first($field) }}</p>@endif @endforeach
</section>
<script type="application/json" data-prices>{!! \Illuminate\Support\Js::encode(array_map(fn ($c) => $buying ? [$c['sell'], $c['buy']] : [$c['sell']], $choices)) !!}</script>
<script>
    (() => {
        const box = document.querySelector('[data-goods]'), out = box.querySelector('[data-total]'), prices = JSON.parse(document.querySelector('[data-prices]').textContent), lines = [...box.querySelectorAll('[data-line]')];
        const n = (i) => parseFloat((i?.value || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
        const show = () => {
            let sum = 0;
            lines.forEach((l, i) => { sum += Math.round(n(l.querySelector('[data-qty]')) * n(l.querySelector('[data-rate]')) * 100) / 100; if (i > 0) l.classList.toggle('hidden', !l.querySelector('select').value && !lines[i - 1].querySelector('select').value); });
            out.classList.toggle('hidden', sum <= 0);
            out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
        };
        lines.forEach((l) => l.querySelector('select').addEventListener('change', (e) => { const p = prices[e.target.value] || ['', '']; l.querySelector('[data-rate]').value = p[0]; const buy = l.querySelector('[data-buy]'); if (buy) buy.value = p[1]; show(); }));
        box.addEventListener('input', show); show();
    })();
</script>
