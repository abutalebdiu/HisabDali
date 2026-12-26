{{--
    M62.02 Rows of clothes of a new order. Boxes for the measurements come
    with the script when the clothes are chosen (the last figures of the
    customer filled in), or with the button "boxes" without it. Needs
    OrderForm::data(). Added by hand (batch 37).
--}}
@php $t = fn (string $f) => __('tailor_orders.fields.'.$f); @endphp
<datalist id="people">@foreach ($people as $one)<option value="{{ $one }}"></option>@endforeach</datalist>
@for ($i = 0; $i < $rows; $i++)
    @php
        $old = fn (string $f, $else = null) => is_array($v = old("lines.$i.$f", $else)) ? '' : (string) $v;
        $kind = $garments->firstWhere('id', $old('garment_id')); $shop = $old('cloth', 'own') === 'shop';
        $known = $kind && $write ? ($last[\App\Modules\TailorMeasures\Support\Measures::key((string) $kind->getKey(), \App\Modules\TailorMeasures\Support\Measures::who($old('for_whom')))] ?? []) : [];
    @endphp
    <div class="border-t border-gray-100 py-3 first:border-t-0" data-row="{{ $i }}" @if ($i > 0 && $kind === null && ! $errors->has("lines.$i.*")) data-spare @endif>
        <div class="grid grid-cols-6 gap-2">
            <div class="col-span-4"><label for="garment_{{ $i }}" class="label">{{ $t('garment_id') }}</label><select id="garment_{{ $i }}" name="lines[{{ $i }}][garment_id]" data-kind @class(['input', 'input-error' => $errors->has("lines.$i.garment_id")])><option value="">{{ __('tailor_orders.form.choose') }}</option>@foreach ($garments as $g)<option value="{{ $g->getKey() }}" @selected($kind?->is($g))>{{ $g->label() }}@if ($g->wage_paisa !== null) · {{ \App\Modules\Ledger\Support\Money::show($g->wage_paisa) }}@endif</option>@endforeach</select>@error("lines.$i.garment_id")<p class="error">{{ $message }}</p>@enderror</div>
            <div class="col-span-2"><x-form.number :name="'lines['.$i.'][pieces]'" :label="$t('pieces')" value="1" :decimals="0" maxlength="3" /></div>
        </div>
        <div class="mt-2 grid grid-cols-2 gap-2"><x-form.text :name="'lines['.$i.'][for_whom]'" :label="$t('for_whom')" maxlength="60" list="people" :placeholder="__('tailor_measures.self')" data-who />
            @if ($ownPrice)<x-form.number :name="'lines['.$i.'][price]'" :label="$t('price')" data-price />@endif</div>
        @unless ($ownPrice)@error("lines.$i.price")<p class="error">{{ $message }}</p>@enderror @endunless
        @if ($write)
            <div class="mt-2" data-boxes>@if ($kind)<p class="help" data-day>{{ isset($known['_day']) ? __('tailor_measures.from_last', ['day' => $known['_day']]) : '' }}</p><div class="grid grid-cols-3 gap-2 sm:grid-cols-4">@foreach ($kind->places() as $place => $word)<x-form.text :name="'lines['.$i.'][figures]['.$place.']'" :label="$word" :value="$known[$place] ?? null" inputmode="decimal" maxlength="12" />@endforeach</div>
                <div class="mt-2"><x-form.text :name="'lines['.$i.'][sit]'" :label="$t('sit')" :value="$known['_sit'] ?? null" maxlength="100" /></div>@endif</div>
        @endif
        <details class="mt-2 text-sm" @if ($shop || filled($old('model')) || filled($old('cloth_words')) || $errors->hasAny(["lines.$i.cloth_item_id", "lines.$i.cloth_qty", "lines.$i.cloth_rate"])) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('tailor_orders.form.cloth_model') }}</summary>
            <div class="mt-2 grid gap-2">
                <x-form.text :name="'lines['.$i.'][model]'" :label="$t('model')" maxlength="300" />
                <fieldset><legend class="label">{{ $t('cloth') }}</legend><label class="mr-4 inline-flex items-center gap-2 py-1"><input type="radio" name="lines[{{ $i }}][cloth]" value="own" @checked(! $shop)> {{ __('tailor_orders.cloth.own') }}</label><label class="inline-flex items-center gap-2 py-1"><input type="radio" name="lines[{{ $i }}][cloth]" value="shop" @checked($shop)> {{ __('tailor_orders.cloth.shop') }}</label></fieldset>
                <x-form.text :name="'lines['.$i.'][cloth_words]'" :label="$t('cloth_words')" maxlength="200" :help="__('tailor_orders.form.cloth_help')" />
                <x-form.checkbox :name="'lines['.$i.'][swatch]'" :label="$t('swatch')" />
                <div class="grid gap-2 rounded-lg bg-gray-50 p-2 sm:grid-cols-3">
                    <x-form.select :name="'lines['.$i.'][cloth_item_id]'" :label="$t('cloth_item_id')" :options="['' => __('tailor_orders.form.choose')] + $cloths" />
                    <x-form.number :name="'lines['.$i.'][cloth_qty]'" :label="$t('cloth_qty')" :decimals="3" /><x-form.number :name="'lines['.$i.'][cloth_rate]'" :label="$t('cloth_rate')" :help="__('tailor_orders.form.rate_help')" />
                </div>
            </div>
        </details>
    </div>
@endfor
<input type="hidden" name="more_rows" value="{{ is_scalar(old('more_rows')) ? (int) old('more_rows') : 0 }}">
<div class="mt-2 flex flex-wrap gap-2"><button type="submit" name="more" value="1" class="btn-secondary" data-more formnovalidate>+ {{ __('tailor_orders.form.more') }}</button>
    @if ($write)<button type="submit" name="boxes" value="1" class="btn-link" data-nojs formnovalidate>{{ __('tailor_orders.form.boxes') }}</button>@endif</div>
<script>
    (() => {
        const kinds = {{ Js::from($kinds) }}, rates = {{ Js::from($rates) }}, last = {{ Js::from($last) }}, words = {{ Js::from(['sit' => __('tailor_orders.fields.sit'), 'day' => __('tailor_measures.from_last', ['day' => '#']), 'sum' => __('tailor_orders.form.sum', ['sum' => '#'])]) }};
        const box = document.querySelector('[data-tailor]') ?? document.currentScript.closest('form'), bangla = '০১২৩৪৫৬৭৮৯', en = @js(app()->getLocale() === 'en'), selfWords = ['নিজে', 'নিজের', 'নিজ', 'self', 'own'];
        const num = (t) => parseFloat(String(t ?? '').replace(/[০-৯]/g, (c) => bangla.indexOf(c))) || 0, say = (t) => en ? String(t) : String(t).replace(/\d/g, (c) => bangla[c]);
        const field = (row, name) => box.querySelector(`[name="lines[${row.dataset.row}][${name}]"]`);
        const boxes = (row) => {
            const kind = kinds[field(row, 'garment_id').value], into = row.querySelector('[data-boxes]');
            if (!into || !kind) { if (into) into.replaceChildren(); return; }
            const who = field(row, 'for_whom').value.trim().toLowerCase(), known = last[field(row, 'garment_id').value + '|' + (selfWords.includes(who) ? '' : who)] ?? {}, i = row.dataset.row;
            const had = {}; into.querySelectorAll('input').forEach((el) => { if (el.dataset.typed) had[el.name] = el.value; });
            const input = (name, label, value) => { const d = document.createElement('div'), l = document.createElement('label'), e = document.createElement('input'); l.className = 'label'; l.textContent = label; e.className = 'input'; e.name = name; e.id = name.replace(/[\[\].]/g, '_'); l.htmlFor = e.id; e.value = had[name] ?? value ?? ''; if (had[name] !== undefined) e.dataset.typed = '1'; d.append(l, e); return d; };
            const grid = document.createElement('div'); grid.className = 'grid grid-cols-3 gap-2 sm:grid-cols-4';
            Object.entries(kind.places).forEach(([key, label]) => { const d = input(`lines[${i}][figures][${key}]`, label, known[key]); d.lastChild.inputMode = 'decimal'; d.lastChild.maxLength = 12; grid.append(d); });
            const p = document.createElement('p'); p.className = 'help'; p.textContent = known._day ? words.day.replace('#', known._day) : '';
            const sit = input(`lines[${i}][sit]`, words.sit, known._sit); sit.className = 'mt-2';
            into.replaceChildren(p, grid, sit);
        };
        const add = () => {
            let taka = 0;
            box.querySelectorAll('[data-row]').forEach((row) => {
                const kind = kinds[field(row, 'garment_id').value]; if (!kind) return;
                const own = field(row, 'price')?.value ?? '';
                taka += (own !== '' ? num(own) : (kind.wage ?? 0) / 100) * Math.max(1, num(field(row, 'pieces').value));
                if (row.querySelector('[value=shop]').checked) { const rate = field(row, 'cloth_rate').value; taka += num(field(row, 'cloth_qty').value) * num(rate !== '' ? rate : rates[field(row, 'cloth_item_id').value]); }
            });
            if (box.querySelector('[name=urgent]').checked) taka += num(box.querySelector('[name=urgent_sum]').value);
            const sum = box.querySelector('[data-sum]'); sum.hidden = taka === 0; sum.textContent = words.sum.replace('#', '৳' + say(taka.toLocaleString('en-IN')));
        };
        box.querySelector('[data-nojs]')?.remove();
        box.querySelectorAll('[data-spare]').forEach((row) => { row.hidden = true; });
        box.addEventListener('input', (e) => { if (e.target.closest('[data-boxes]')) e.target.dataset.typed = '1'; add(); });
        box.addEventListener('change', (e) => { if (e.target.matches('[data-kind], [data-who]')) boxes(e.target.closest('[data-row]')); add(); });
        box.querySelector('[data-more]').addEventListener('click', (e) => { const row = box.querySelector('[data-spare]'); if (!row) return; e.preventDefault(); row.hidden = false; row.removeAttribute('data-spare'); row.querySelector('select').focus(); });
        window.addEventListener('DOMContentLoaded', add);
    })();
</script>
