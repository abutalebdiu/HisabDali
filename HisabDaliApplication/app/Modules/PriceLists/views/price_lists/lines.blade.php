{{--
    M12.06 Rate editor of one price list (Added by hand, batch 9). The rates
    already on the list show with their item fixed (unit and rate can be
    changed, or the row taken off); empty rows below add items. Saving sends
    every row and replaces the list's rates (PriceLists::saveLines). A rate is
    taka per the unit picked; PriceBook turns it into the item's other units.
    Needs: $priceList, $lines, $units (item id => unit options), $items
    (SalesForms::itemChoices), $emptyRows, $maxLines.
--}}
@php
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
    $itemOptions = collect($items)->map(fn ($i) => $i['name'])->all();
    $old = old('lines');
    $existing = $lines->map(fn ($l) => [
        'item_id' => (string) $l->item_id,
        'name' => (string) ($l->item?->name ?? '—'),
        'unit_id' => (string) $l->unit_id,
        'rate' => Money::toTaka((int) $l->rate_paisa),
        'units' => $units[(string) $l->item_id] ?? [],
    ])->values()->all();
@endphp
<x-layouts.panel :title="__('price_lists.lines.title', ['name' => $priceList->name])">
    <a href="{{ route('panel.price_lists.show', $priceList) }}" class="btn-link !px-0">← {{ $priceList->name }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('price_lists.lines.title', ['name' => $priceList->name]) }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('price_lists.lines.intro') }}</p>

    <form method="POST" action="{{ route('panel.price_lists.lines_save', $priceList) }}" class="space-y-3 max-w-4xl" novalidate data-rate-form>
        @csrf
        @method('PUT')
        @error('lines')<p class="error">{{ $message }}</p>@enderror

        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead>
                    <tr>
                        <th class="min-w-[12rem]">{{ __('price_lists.lines.item') }}</th>
                        <th class="min-w-[9rem]">{{ __('price_lists.lines.unit') }}</th>
                        <th class="min-w-[8rem] text-right">{{ __('price_lists.lines.rate') }}</th>
                        <th class="text-right">{{ __('price_lists.lines.remove') }}</th>
                    </tr>
                </thead>
                <tbody data-rows>
                    @php $n = 0; @endphp
                    @foreach ($existing as $row)
                        @php $o = is_array($old) ? ($old[$n] ?? []) : []; @endphp
                        <tr data-row>
                            <td>
                                <input type="hidden" name="lines[{{ $n }}][item_id]" value="{{ $row['item_id'] }}">
                                <span class="font-medium">{{ $row['name'] }}</span>
                                @error("lines.$n.item_id")<p class="error">{{ $message }}</p>@enderror
                            </td>
                            <td><x-form.select name="lines[{{ $n }}][unit_id]" :value="$o['unit_id'] ?? $row['unit_id']" :options="$row['units']" :aria-label="__('price_lists.lines.unit')" /></td>
                            <td><x-form.number name="lines[{{ $n }}][rate]" :value="$row['rate']" :decimals="2" class="text-right" :aria-label="__('price_lists.lines.rate')" /></td>
                            <td class="text-right"><input type="checkbox" name="lines[{{ $n }}][remove]" value="1" class="h-4 w-4" aria-label="{{ __('price_lists.lines.remove') }}" @checked(! empty($o['remove']))></td>
                        </tr>
                        @php $n++; @endphp
                    @endforeach
                    @for ($e = 0; $e < $emptyRows; $e++)
                        @php
                            $o = is_array($old) ? ($old[$n] ?? []) : [];
                            $info = $items[(string) ($o['item_id'] ?? '')] ?? null;
                        @endphp
                        <tr data-row data-new>
                            <td><x-form.select name="lines[{{ $n }}][item_id]" :value="$o['item_id'] ?? ''" :options="$itemOptions" data-item :aria-label="__('price_lists.lines.item')" /></td>
                            <td><x-form.select name="lines[{{ $n }}][unit_id]" :value="$o['unit_id'] ?? ($info['unit'] ?? '')" :options="$info['units'] ?? []" data-unit :aria-label="__('price_lists.lines.unit')" /></td>
                            <td><x-form.number name="lines[{{ $n }}][rate]" :value="null" :decimals="2" class="text-right" :aria-label="__('price_lists.lines.rate')" /></td>
                            <td></td>
                        </tr>
                        @php $n++; @endphp
                    @endfor
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary" data-add-row>+ {{ __('price_lists.lines.more') }}</button>
            <span class="text-xs text-gray-500">{{ __('price_lists.lines.max', ['max' => Display::number($maxLines)]) }}</span>
        </div>

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn-primary">{{ __('price_lists.lines.save') }}</button>
            <a href="{{ route('panel.price_lists.show', $priceList) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    <script>
        (() => {
            const items = @json($items);
            const form = document.querySelector('[data-rate-form]');
            const body = form.querySelector('[data-rows]');
            const setUnits = (row, info) => {
                const unit = row.querySelector('[data-unit]');
                unit.innerHTML = '';
                if (!info) return;
                Object.entries(info.units).forEach(([id, label]) => {
                    const o = document.createElement('option');
                    o.value = id; o.textContent = label; o.selected = id === info.unit;
                    unit.appendChild(o);
                });
            };
            body.addEventListener('change', (e) => {
                if (!e.target.matches('[data-item]')) return;
                setUnits(e.target.closest('[data-row]'), items[e.target.value]);
            });
            form.querySelector('[data-add-row]').addEventListener('click', () => {
                const rows = body.querySelectorAll('[data-row]');
                if (rows.length >= {{ (int) $maxLines }}) return;
                const template = body.querySelector('[data-new]');
                if (!template) return;
                const copy = template.cloneNode(true);
                const n = rows.length;
                copy.querySelectorAll('[name]').forEach((el) => {
                    el.name = el.name.replace(/lines\[\d+\]/, `lines[${n}]`);
                    el.id = el.name.replace(/[\[\]\.]/g, '_');
                    el.value = '';
                    el.removeAttribute('aria-invalid');
                    el.classList.remove('input-error');
                });
                copy.querySelectorAll('.error').forEach((p) => p.remove());
                copy.querySelector('[data-unit]').innerHTML = '';
                body.appendChild(copy);
                copy.querySelector('[data-item]').focus();
            });
        })();
    </script>
</x-layouts.panel>
