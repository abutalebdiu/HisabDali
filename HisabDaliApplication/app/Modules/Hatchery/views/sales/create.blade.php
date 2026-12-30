{{--
    M85.05 Spawn and fry to one buyer: several rows. Works without javascript;
    the small script shows the sum and one more row. Needs $lots, $options,
    $stages, $first, $party, $units, $n, $most, $formKey, and the lists of
    HatchPages::pays(). Added by hand (batch 47).
--}}
@php $unitNames = []; foreach ($units as $stage => $list) { foreach (array_keys($list) as $u) { $unitNames[$u] = __('hatchery.units.'.$u); } } $rows = is_array(old('lines')) ? old('lines') : []; $sizes = array_merge(...array_values($units)); $val = fn ($i, $k) => is_array($rows[$i] ?? null) && is_scalar($rows[$i][$k] ?? null) ? (string) $rows[$i][$k] : null; @endphp
<x-layouts.panel :title="__('hatchery.new_sale')">
    <a href="{{ route('panel.hatchery.sales.index') }}" class="btn-link !px-0">← {{ __('hatchery.sales') }}</a>
    <h1 class="my-3 text-xl font-semibold sm:text-2xl">{{ __('hatchery.new_sale') }}</h1>
    @if ($options === [])<p class="card max-w-3xl text-gray-600">{{ __('hatchery.none_here') }}</p>
    @else
    <form method="POST" action="{{ route('panel.hatchery.sales.store') }}" class="max-w-3xl space-y-4" novalidate data-hatch-sale data-sizes="{{ json_encode($sizes) }}">@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        <section class="card space-y-4" aria-label="{{ __('hatchery.parts.sale') }}"><x-form.date name="day" :label="__('hatchery.fields.day')" :value="$today" :max="$today" required />
            <p class="help">{{ __('hatchery.help.rate') }} {{ __('hatchery.help.free') }}</p>@error('lines')<p class="error" role="alert">{{ $message }}</p>@enderror
            @for ($i = 0; $i < $most; $i++)
                @php $lot = $val($i, 'lot_id') ?? ($i === 0 ? $first : null); $unit = $val($i, 'unit') ?? (($stages[$lot] ?? 'spawn') === 'fry' ? 'thousand' : 'gram'); @endphp
                <fieldset class="space-y-2 rounded-lg border border-gray-200 p-3" data-row @if ($i >= $n) hidden @endif><legend class="px-1 text-sm text-gray-600">{{ \App\Support\Display::number($i + 1) }}</legend>
                    <div><label class="label" for="lot_{{ $i }}">{{ __('hatchery.fields.lot') }}</label><select class="input" id="lot_{{ $i }}" name="lines[{{ $i }}][lot_id]"><option value="">{{ __('ui.select_one') }}</option>@foreach ($options as $id => $name)<option value="{{ $id }}" data-stage="{{ $stages[$id] }}" @selected($lot === (string) $id)>{{ $name }}</option>@endforeach</select>@error('lines.'.$i.'.lot_id')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <x-form.number :name="'lines['.$i.'][qty]'" :id="'qty_'.$i" :label="__('hatchery.fields.qty')" :decimals="3" class="text-lg" />
                        <div><label class="label" for="unit_{{ $i }}">{{ __('hatchery.fields.unit') }}</label><select class="input" id="unit_{{ $i }}" name="lines[{{ $i }}][unit]">@foreach ($unitNames as $u => $name)<option value="{{ $u }}" @selected($unit === $u)>{{ $name }}</option>@endforeach</select>@error('lines.'.$i.'.unit')<p class="error">{{ $message }}</p>@enderror</div>
                        <x-form.number :name="'lines['.$i.'][rate]'" :id="'rate_'.$i" :label="__('hatchery.fields.rate')" class="text-lg" />
                        <x-form.number :name="'lines['.$i.'][free]'" :id="'free_'.$i" :label="__('hatchery.fields.free')" :decimals="0" />
                    </div></fieldset>
            @endfor
            <button type="button" class="btn-secondary hidden" data-more>{{ __('hatchery.more_rows') }}</button>
            <p class="hidden text-lg font-semibold" data-total data-word="{{ __('hatchery.total') }}" aria-live="polite"></p>
        </section>
        <section class="card space-y-3" aria-label="{{ __('hatchery.parts.pay') }}"><h2 class="font-semibold">{{ __('hatchery.parts.pay') }}</h2>@include('hatchery::partials.pay', ['pays' => ['now', 'part', 'due'], 'party' => $party])<p class="help">{{ __('hatchery.help.party') }}</p></section>
        <section class="card grid gap-3 sm:grid-cols-2" aria-label="{{ __('hatchery.parts.extra') }}"><x-form.number name="carriage" :label="__('hatchery.fields.carriage')" /><x-form.text name="note" :label="__('hatchery.fields.note')" maxlength="300" /></section>
        <button type="submit" class="btn-primary w-full justify-center text-lg sm:w-auto">{{ __('hatchery.save_sale') }}</button>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-hatch-sale]'), out = form.querySelector('[data-total]'), more = form.querySelector('[data-more]'), rows = [...form.querySelectorAll('[data-row]')], sizes = JSON.parse(form.dataset.sizes);
            const n = (el) => parseFloat((el?.value ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
            const f = (i, k) => form.elements['lines[' + i + '][' + k + ']'];
            const show = () => {
                const sum = rows.reduce((s, r, i) => s + Math.round(n(f(i, 'qty')) * n(f(i, 'rate')) * 100) / 100, 0);
                out.classList.toggle('hidden', !(sum > 0));
                out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
                more.classList.toggle('hidden', !rows.some((r) => r.hidden));
            };
            more.addEventListener('click', () => { const r = rows.find((x) => x.hidden); if (r) r.hidden = false; show(); });
            rows.forEach((r, i) => f(i, 'lot_id').addEventListener('change', (e) => {
                const fry = e.target.selectedOptions[0]?.dataset.stage === 'fry', unit = f(i, 'unit');
                if (e.target.value && ['gram', 'kg'].includes(unit.value) === fry) unit.value = fry ? 'thousand' : 'gram';
            }));
            form.addEventListener('input', show); show();
        })();
    </script>
    @endif
</x-layouts.panel>
