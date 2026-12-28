{{--
    M14.02 Barcode labels: pick items (only items with a code) and how many
    copies of each, the layout (A4 sheet or a label roll), whether to show
    the price and of which kind (retail / wholesale, from the outlet's
    price lists). Opens the print page. Written by hand (batch 9).
    Needs: $items, $preset, $withoutCode, $outlets, $outletId, $rows,
    $layouts, $kinds.
--}}
@php
    use App\Support\Display;
    $oldRows = array_values(array_filter((array) old('items', []), 'is_array'));
    $kindOptions = collect($kinds)->mapWithKeys(fn ($k) => [$k => __('outlets.options.price_kind.'.$k)])->all();
    $layoutOptions = collect($layouts)->mapWithKeys(fn ($l) => [$l => __('pos.labels.layouts.'.$l)])->all();
    $count = max($rows, count($oldRows));
@endphp
<x-layouts.panel :title="__('pos.labels.title')">
    <a href="{{ route('panel.pos.index') }}" class="btn-link !px-0">← {{ __('pos.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('pos.labels.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('pos.labels.intro') }}</p>

    @if ($withoutCode > 0)
        <p class="card border-amber-300 bg-amber-50 text-sm text-amber-900 mb-4 max-w-3xl">{{ __('pos.labels.without_code', ['count' => Display::number($withoutCode)]) }}</p>
    @endif

    @if ($items === [])
        <p class="card text-gray-600">{{ __('pos.labels.no_items') }}</p>
    @else
        <form method="GET" action="{{ route('panel.pos.labels_print') }}" target="_blank" class="space-y-4 max-w-3xl" novalidate data-label-form>
            @error('items')<p class="error">{{ $message }}</p>@enderror
            <section class="card space-y-2" data-rows>
                @for ($i = 0; $i < $count; $i++)
                    <div class="grid grid-cols-3 gap-2" data-row>
                        <div class="col-span-2">
                            <x-form.select name="items[{{ $i }}][item_id]" :label="$i === 0 ? __('pos.labels.item') : null" :value="$oldRows[$i]['item_id'] ?? ($preset[$i] ?? '')" :options="$items" />
                        </div>
                        <x-form.number name="items[{{ $i }}][copies]" :label="$i === 0 ? __('pos.labels.copies') : null" :value="$oldRows[$i]['copies'] ?? ($copies[$preset[$i] ?? ''] ?? 1)" :decimals="0" />
                    </div>
                @endfor
                <button type="button" class="btn-link !px-0" data-add-row>+ {{ __('pos.labels.add_row') }}</button>
            </section>

            <section class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="layout" :label="__('pos.labels.layout')" :value="old('layout', \App\Modules\Pos\Support\PosSettings::get('labels.default_layout'))" :options="$layoutOptions" />
                <x-form.select name="kind" :label="__('pos.labels.kind')" :value="old('kind', 'retail')" :options="$kindOptions" />
                @if ($outlets !== [])
                    <x-form.select name="outlet_id" :label="__('pos.labels.outlet')" :value="old('outlet_id', request('outlet_id', $outletId))" :options="$outlets" :help="__('pos.labels.outlet_help')" />
                @endif
                <div class="self-end">
                    <x-form.checkbox name="show_price" :label="__('pos.labels.show_price')" :checked="(bool) old('show_price', \App\Modules\Pos\Support\PosSettings::get('labels.show_price'))" />
                </div>
            </section>

            <button type="submit" class="btn-primary">{{ __('pos.labels.print') }}</button>
        </form>

        <script>
            (() => {
                const form = document.querySelector('[data-label-form]');
                const box = form.querySelector('[data-rows]');
                form.querySelector('[data-add-row]').addEventListener('click', () => {
                    const rows = box.querySelectorAll('[data-row]');
                    const copy = rows[rows.length - 1].cloneNode(true);
                    const n = rows.length;
                    copy.querySelectorAll('[name]').forEach((el) => {
                        el.name = el.name.replace(/items\[\d+\]/, `items[${n}]`);
                        el.id = el.name.replace(/[\[\]\.]/g, '_');
                        el.value = el.tagName === 'SELECT' ? '' : '1';
                    });
                    copy.querySelectorAll('label, .error, .help').forEach((l) => l.remove());
                    rows[rows.length - 1].after(copy);
                });
            })();
        </script>
    @endif
</x-layouts.panel>
