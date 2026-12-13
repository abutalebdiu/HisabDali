{{--
    M09.01 Opening stock (FR-M09.01-03): date, then one block per item:
    item, store, quantity in a unit of the item, price per unit. The unit
    list follows the item (base unit, its pack, মণ ...). Before saving, the
    page asks about MSG-M09.01-06 (entered before) and MSG-M09.01-07 (zero
    price). Written by hand (batch 3).
--}}
@php $itemOptions = collect($items)->map(fn ($i) => $i['name'])->all(); @endphp
<x-layouts.panel :title="__('stock.opening.title')">
    <a href="{{ route('panel.stock.index') }}" class="btn-link !px-0">← {{ __('stock.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('stock.opening.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('stock.opening.intro') }}</p>


    <form method="POST" action="{{ route('panel.stock.opening_store') }}" class="space-y-4 max-w-4xl" novalidate>
        @csrf

        @if ($warnings)
            <div class="card border-amber-300 bg-amber-50 space-y-3" role="alert">
                @foreach ($warnings['duplicates'] as $text)
                    <p class="text-sm text-amber-900">{{ $text }}</p>
                @endforeach
                @if ($warnings['duplicates'] !== [])
                    <x-form.checkbox name="confirm_duplicate" :label="__('stock.opening.confirm_duplicate')" :checked="false" />
                @endif
                @if ($warnings['zero'] !== [])
                    <p class="text-sm text-amber-900">{{ implode(', ', $warnings['zero']) }}: {{ __('stock.opening.zero_price') }}</p>
                    <x-form.checkbox name="confirm_zero" :label="__('stock.opening.confirm_zero')" :checked="false" />
                @endif
            </div>
        @endif

        <div class="card grid gap-4 sm:grid-cols-2">
            <x-form.text type="date" name="entry_date" :label="__('stock.date')" :value="old('entry_date', now('Asia/Dhaka')->toDateString())" required max="{{ now('Asia/Dhaka')->toDateString() }}" />
            <x-form.text name="notes" :label="__('stock.notes')" :value="old('notes')" maxlength="500" />
        </div>

        @error('lines')<p class="error">{{ $message }}</p>@enderror

        @for ($i = 0; $i < $rows; $i++)
            @php $itemId = old("lines.$i.item_id", $i === 0 ? $preset : ''); @endphp
            <fieldset class="card grid gap-3 sm:grid-cols-6" data-opening-line>
                <legend class="text-xs text-gray-500 px-1">{{ __('stock.opening.line', ['n' => \App\Support\Display::number($i + 1)]) }}</legend>
                <div class="sm:col-span-3">
                    <x-form.select name="lines[{{ $i }}][item_id]" :label="__('stock.item')" :value="$itemId" :options="$itemOptions" data-item />
                </div>
                <div class="sm:col-span-3">
                    <x-form.select name="lines[{{ $i }}][store_id]" :label="__('stock.store')" :value="old('lines.'.$i.'.store_id', $defaultStore)" :options="$stores" />
                </div>
                <div class="sm:col-span-2">
                    <x-form.number name="lines[{{ $i }}][qty]" :label="__('stock.qty')" :value="old('lines.'.$i.'.qty')" :decimals="3" inputmode="decimal" />
                </div>
                <div class="sm:col-span-2">
                    <x-form.select name="lines[{{ $i }}][unit_id]" :label="__('stock.unit')" :value="old('lines.'.$i.'.unit_id', $itemId ? ($items[$itemId]['unit'] ?? '') : '')" :options="$itemId ? ($items[$itemId]['units'] ?? []) : []" :help="$itemId ? null : __('stock.opening.unit_help')" data-unit />
                </div>
                <div class="sm:col-span-2">
                    <x-form.number name="lines[{{ $i }}][rate]" :label="__('stock.rate')" :value="old('lines.'.$i.'.rate', $itemId ? ($items[$itemId]['rate'] ?? '') : '')" :decimals="4" inputmode="decimal" data-rate />
                </div>
            </fieldset>
        @endfor

        <div class="flex flex-wrap gap-2 items-center">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            @if ($rows < $max)
                <a href="{{ route('panel.stock.opening_create', ['rows' => min($max, $rows + 5)]) }}" class="btn-secondary">+ {{ __('stock.opening.more_lines') }}</a>
            @endif
            <a href="{{ route('panel.stock.index') }}" class="btn-link">{{ __('ui.cancel') }}</a>
            <span class="text-xs text-gray-500">{{ __('stock.opening.max_lines', ['max' => \App\Support\Display::number($max)]) }}</span>
        </div>
    </form>

    <script>
        (() => {
            const items = @json($items);
            document.querySelectorAll('[data-opening-line]').forEach((line) => {
                const item = line.querySelector('[data-item]');
                const unit = line.querySelector('[data-unit]');
                const rate = line.querySelector('[data-rate]');
                item?.addEventListener('change', () => {
                    const info = items[item.value];
                    unit.innerHTML = '';
                    if (! info) return;
                    Object.entries(info.units).forEach(([id, label]) => {
                        const o = document.createElement('option');
                        o.value = id; o.textContent = label; o.selected = id === info.unit;
                        unit.appendChild(o);
                    });
                    if (rate && rate.value === '' && info.rate !== '') rate.value = info.rate;
                });
            });
        })();
    </script>
</x-layouts.panel>
