{{--
    M09.02 Change stock: pick what happened (move, found more, found less,
    damaged, count), then item, store(s), quantity and unit, cost when the
    item has none (MSG-M09.02-04) and the reason (MSG-M09.02-02). The page
    shows what the store holds now; for a count it shows the difference
    before saving (MSG-M09.02-10). Written by hand (batch 3). Batch 7: the
    lot picker for items kept by lot (Lots module, FR-M09.03-06).
--}}
@php
    use App\Modules\Stock\Models\StockEntry;
    $itemOptions = collect($items)->map(fn ($i) => $i['name'])->all();
    $itemId = old('item_id', $preset);
    $current = old('kind', $kind);
@endphp
<x-layouts.panel :title="__('stock.movement.title')">
    <a href="{{ route('panel.stock.index') }}" class="btn-link !px-0">← {{ __('stock.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('stock.movement.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('stock.movement.intro') }}</p>


    <form method="POST" action="{{ route('panel.stock.move_store') }}" class="space-y-4 max-w-3xl" novalidate id="move-form">
        @csrf

        <fieldset class="card">
            <legend class="font-semibold mb-2">{{ __('stock.movement.choose_kind') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach (StockEntry::KINDS as $k)
                    <label class="flex items-start gap-3 rounded-xl border border-gray-200 p-3 cursor-pointer has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50">
                        <input type="radio" name="kind" value="{{ $k }}" @checked($current === $k) class="mt-1" data-kind>
                        <span>
                            <span class="font-medium block">{{ __('stock.kinds.'.$k) }}</span>
                            <span class="text-xs text-gray-600">{{ __('stock.kind_help.'.$k) }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('kind')<p class="error">{{ $message }}</p>@enderror
        </fieldset>

        <div class="card grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <x-form.select name="item_id" :label="__('stock.item')" :value="$itemId" :options="$itemOptions" required data-item />
            </div>
            <x-form.select name="store_id" :label="__('stock.movement.from_store')" :value="old('store_id', $defaultStore)" :options="$stores" required data-store />
            <div data-only="transfer">
                <x-form.select name="to_store_id" :label="__('stock.movement.to_store')" :value="old('to_store_id')" :options="$stores" />
            </div>
            <p class="sm:col-span-2 text-sm text-gray-600" data-on-hand></p>
            <div>
                <x-form.number name="qty" :label="__('stock.qty')" :value="old('qty')" :decimals="3" inputmode="decimal" required data-qty />
                <p class="help hidden" data-only="count">{{ __('stock.movement.counted') }}</p>
            </div>
            <x-form.select name="unit_id" :label="__('stock.unit')" :value="old('unit_id', $itemId ? ($items[$itemId]['unit'] ?? '') : '')" :options="$itemId ? ($items[$itemId]['units'] ?? []) : []" required data-unit />
            {{-- M09.03 (batch 7, Lots module): which lot, for items kept by lot; empty = the pick order (FEFO). --}}
            @if ($lotPicker = \Illuminate\Support\Facades\Route::has('panel.lots.pick'))
                <div class="sm:col-span-2 hidden space-y-2" data-lots>
                    <label for="lot_id" class="label">{{ __('lots.picker.label') }}</label>
                    <select name="lot_id" id="lot_id" class="input" data-lot>
                        <option value="">{{ __('lots.picker.auto') }}</option>
                    </select>
                    <p class="help">{{ __('lots.picker.help') }}</p>
                    @error('lot_id')<p class="error">{{ $message }}</p>@enderror
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="confirm_expired" value="1" @checked(old('confirm_expired')) class="h-4 w-4 rounded border-gray-300 text-emerald-600">
                        {{ __('lots.picker.confirm_expired') }}
                    </label>
                </div>
            @endif
            <p class="sm:col-span-2 text-sm font-medium text-indigo-800 bg-indigo-50 rounded-xl px-3 py-2 hidden" data-count-preview></p>
            <div data-only="adjust_in count">
                <x-form.number name="rate" :label="__('stock.rate')" :value="old('rate')" :decimals="4" inputmode="decimal" :help="__('stock.movement.rate_help')" />
            </div>
            <x-form.text type="date" name="entry_date" :label="__('stock.date')" :value="old('entry_date', now('Asia/Dhaka')->toDateString())" required max="{{ now('Asia/Dhaka')->toDateString() }}" />
            <div class="sm:col-span-2">
                <x-form.text name="reason" :label="__('stock.reason')" :value="old('reason')" maxlength="200" :help="__('stock.movement.reason_required')" />
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.stock.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    <script>
        (() => {
            const items = @json($items);
            const onHand = @json($onHand);
            const words = @json(['now' => __('stock.movement.available', ['qty' => '__Q__']), 'preview' => __('stock.movement.count_preview', ['book' => '__B__', 'counted' => '__C__', 'difference' => '__D__'])]);
            const form = document.getElementById('move-form');
            const item = form.querySelector('[data-item]');
            const unit = form.querySelector('[data-unit]');
            const store = form.querySelector('[data-store]');
            const qty = form.querySelector('[data-qty]');
            const hint = form.querySelector('[data-on-hand]');
            const preview = form.querySelector('[data-count-preview]');
            const digits = (s) => String(s).replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
            const kind = () => form.querySelector('[data-kind]:checked')?.value;
            const unitFactor = () => { const t = unit.selectedOptions[0]?.textContent.match(/\(([\d.,০-৯]+)/); return t ? parseFloat(digits(t[1]).replace(/,/g, '')) : 1; };
            const base = () => items[item.value] ? Object.values(items[item.value].units)[0] : '';
            function refresh() {
                const k = kind();
                form.querySelectorAll('[data-only]').forEach((el) => el.classList.toggle('hidden', ! el.dataset.only.split(' ').includes(k)));
                const have = parseFloat(onHand[item.value]?.[store.value] ?? '0');
                hint.textContent = item.value ? words.now.replace('__Q__', have + ' ' + base()) : '';
                if (k === 'count' && item.value && qty.value !== '') {
                    const counted = parseFloat(digits(qty.value).replace(/,/g, '')) * unitFactor();
                    const diff = Math.round((counted - have) * 1000) / 1000;
                    preview.textContent = words.preview.replace('__B__', have).replace('__C__', counted).replace('__D__', (diff > 0 ? '+' : '') + diff);
                    preview.classList.remove('hidden');
                } else {
                    preview.classList.add('hidden');
                }
            }
            item.addEventListener('change', () => {
                const info = items[item.value];
                unit.innerHTML = '';
                if (info) Object.entries(info.units).forEach(([id, label]) => {
                    const o = document.createElement('option');
                    o.value = id; o.textContent = label; o.selected = id === info.unit;
                    unit.appendChild(o);
                });
                refresh();
            });
            [store, qty, unit].forEach((el) => el.addEventListener('input', refresh));
            [store, unit].forEach((el) => el.addEventListener('change', refresh));
            form.querySelectorAll('[data-kind]').forEach((el) => el.addEventListener('change', refresh));
            refresh();

            // M09.03 (batch 7): lots of the item in the "from" store, in the pick order.
            const lotBox = form.querySelector('[data-lots]');
            const lotSelect = form.querySelector('[data-lot]');
            const lotUrl = @json(! empty($lotPicker) ? route('panel.lots.pick') : null);
            const oldLot = @json(old('lot_id'));
            const lotKinds = ['transfer', 'adjust_out', 'damage'];
            const showLots = () => lotBox && lotBox.classList.toggle('hidden', ! (lotBox.dataset.tracks && lotKinds.includes(kind())));
            async function loadLots() {
                if (! lotBox || ! lotUrl) return;
                lotSelect.querySelectorAll('option:not([value=""])').forEach((o) => o.remove());
                lotBox.dataset.tracks = '';
                if (item.value && store.value) {
                    try {
                        const res = await fetch(lotUrl + '?' + new URLSearchParams({ item: item.value, store: store.value }), { headers: { Accept: 'application/json' } });
                        const data = res.ok ? await res.json() : { tracks: false };
                        lotBox.dataset.tracks = data.tracks ? '1' : '';
                        (data.lots || []).filter((l) => l.id).forEach((l) => {
                            const o = document.createElement('option');
                            o.value = l.id;
                            o.textContent = [l.label, l.balance_text, ...(l.chips || [])].join(' · ');
                            o.selected = l.id === oldLot;
                            lotSelect.appendChild(o);
                        });
                    } catch (e) { lotBox.dataset.tracks = ''; }
                }
                showLots();
            }
            if (lotBox) {
                form.querySelectorAll('[data-kind]').forEach((el) => el.addEventListener('change', showLots));
                [item, store].forEach((el) => el.addEventListener('change', loadLots));
                loadLots();
            }
        })();
    </script>
</x-layouts.panel>
