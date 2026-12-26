{{-- M61.01 "শুকালাম" or "ভাঙালাম": what went in and what came out. Works without javascript; the small script shows what is missing. Needs $kind, $plan, $paddy, $outs, $beside, $prices, $first, $stock, $maund, $formKey, $today, $stores, $store. Added by hand (batch 37). --}}
@php
    use App\Modules\MillRuns\Models\MillRun; use App\Modules\MillRuns\Support\Kilos; use App\Modules\Stock\Support\Num;
    $dry = $kind === MillRun::DRY; $one = __('mill_runs.units.one_maund', ['kg' => Kilos::kg($maund)]);
    $have = $plan ? Num::parse((string) $plan->qty, Num::QTY) : null;
@endphp
<x-layouts.panel :title="__('mill_runs.new.'.$kind)">
    <a href="{{ route('panel.mill_runs.index') }}" class="btn-link !px-0">← {{ __('mill_runs.title') }}</a>
    <h1 class="mb-1 text-xl font-semibold">{{ __('mill_runs.new.'.$kind) }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('mill_runs.help.'.$kind) }}</p>
    <form method="POST" action="{{ route('panel.mill_runs.store') }}" class="max-w-3xl space-y-4" novalidate data-run="{{ $maund / 1000 }}">@csrf
        <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}"><input type="hidden" name="kind" value="{{ $kind }}">@if ($plan)<input type="hidden" name="run_id" value="{{ $plan->getKey() }}">@endif
        @foreach (['form', 'form_key', 'kind', 'beside'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card space-y-3"><h2 class="font-semibold">{{ __('mill_runs.parts.in.'.$kind) }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.date name="day" :label="__('mill_runs.fields.'.($dry ? 'day_dry' : 'day'))" :value="$plan && $plan->day->toDateString() <= $today ? $plan->day->toDateString() : $today" :max="$today" required />
                <x-form.select name="item_id" :label="__('mill_runs.fields.item_id')" :options="$paddy" :value="$plan?->item_id ?? $first['in']" required :help="__('mill_runs.help.stock', ['stock' => implode(', ', array_map(fn ($name, $milli) => $name.' '.Kilos::text($milli, $maund), array_keys($stock), $stock))])" />
                <x-form.number name="in_maunds" :label="__('mill_runs.fields.in_maunds')" :decimals="3" :help="$one" />
                <x-form.number name="in_kilos" :label="__('mill_runs.fields.in_kilos')" :value="$have === null ? null : Kilos::plain($have)" :decimals="3" :help="__('mill_runs.help.kilos')" />
            </div>
        </section>
        <section class="card space-y-3"><h2 class="font-semibold">{{ __('mill_runs.parts.out.'.$kind) }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.select name="out_item_id" :label="__('mill_runs.fields.out_item_id.'.$kind)" :options="$outs" :value="$first['out']" required />
                @if ($dry)<div class="grid grid-cols-2 gap-3"><x-form.number name="out_maunds" :label="__('mill_runs.fields.out_maunds')" :decimals="3" /><x-form.number name="out_kilos" :label="__('mill_runs.fields.out_kilos')" :decimals="3" /></div>
                @else<x-form.number name="out_kilos" :label="__('mill_runs.fields.rice_kilos')" :decimals="3" />@endif
            </div>
            @if (! $dry)
                @foreach ($beside as $i => $good)
                    <fieldset class="rounded-lg border border-gray-200 p-3"><legend class="px-1 font-medium">{{ $good->label() }}</legend><input type="hidden" name="beside[{{ $i }}][item_id]" value="{{ $good->item_id }}">
                        <div class="grid grid-cols-2 gap-3"><x-form.number :name="'beside['.$i.'][qty]'" :label="__('mill_runs.fields.beside_qty')" :decimals="3" /><x-form.number :name="'beside['.$i.'][price]'" :label="__('mill_runs.fields.beside_price')" :value="$prices[(string) $good->item_id] ?? null" /></div></fieldset>
                @endforeach
                <p class="help">{{ __('mill_runs.help.beside') }}</p>
            @endif
            <p class="hidden rounded-lg bg-emerald-50 px-3 py-2 font-semibold" data-left data-word="{{ __('mill_runs.live.left') }}" data-more="{{ __('mill_runs.live.more') }}" aria-live="polite"></p>
        </section>
        <details class="card" @if ($errors->hasAny(['days', 'moisture_from', 'moisture_to', 'way', 'note', 'store_id'])) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __('mill_runs.more.'.$kind) }}</summary>
            <div class="mt-3 space-y-3">
                @if ($dry)<div class="grid gap-3 sm:grid-cols-3"><x-form.number name="days" :label="__('mill_runs.fields.days')" :decimals="0" /><x-form.number name="moisture_from" :label="__('mill_runs.fields.moisture_from')" :decimals="1" /><x-form.number name="moisture_to" :label="__('mill_runs.fields.moisture_to')" :decimals="1" /></div><p class="help">{{ __('mill_runs.help.moisture') }}</p>@endif
                <x-form.select name="way" :label="__('mill_runs.fields.way')" :options="(array) __('mill_runs.ways.'.$kind)" />
                @if ($stores !== [])<x-form.select name="store_id" :label="__('mill_runs.fields.store_id')" :options="$stores" :value="$store" />@endif
                <x-form.text name="note" :label="__('mill_runs.fields.note')" :value="$plan?->note" maxlength="200" />
            </div></details>
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-run]'), maund = parseFloat(form.dataset.run), box = form.querySelector('[data-left]'), bn = {{ app()->getLocale() === 'bn' ? 'true' : 'false' }};
            const num = (v) => parseFloat((v ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/,/g, '')) || 0, read = (n) => num(form.elements[n]?.value);
            const say = (v) => { const s = v.toLocaleString('en-IN', {maximumFractionDigits: 3}); return bn ? s.replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : s; };
            const sum = () => {
                const went = read('in_maunds') * maund + read('in_kilos'), came = read('out_maunds') * maund + read('out_kilos') + [...form.querySelectorAll('[name$="[qty]"]')].reduce((a, e) => a + num(e.value), 0), left = went - came;
                box.classList.toggle('hidden', went <= 0 || came <= 0);
                box.textContent = (left < -0.0005 ? box.dataset.more : box.dataset.word).replace(':in', say(went)).replace(':out', say(came)).replace(':left', say(Math.abs(left)));
            };
            form.addEventListener('input', sum); sum();
        })();
    </script>
</x-layouts.panel>
