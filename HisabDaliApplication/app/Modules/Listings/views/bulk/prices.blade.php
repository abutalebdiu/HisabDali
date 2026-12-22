{{--
    M15.10 c) Prices and online quantities of many products on one page. An
    empty price means the product's own (shown inside the box). The "raise
    or lower" box only fills in the price boxes; nothing changes before
    Save. The online quantity shows for people who may change the online
    stock (M09.05). Needs: $rows (variants), $cells, $categories, $search,
    $category, $status. Added by hand (batch 12).
--}}
@php
    use App\Modules\Listings\Models\OnlineListing;
    use App\Modules\OnlineStock\Support\OnlineMath;
    use App\Support\Display;
    $modes = (array) __('online_allotments.options.mode');
@endphp
<x-layouts.panel :title="__('listing_bulk.prices.title')">
    <a href="{{ route('panel.online_listings.index') }}" class="btn-link !px-0 text-sm">← {{ __('online_listings.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('listing_bulk.prices.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('listing_bulk.prices.intro') }}</p>

    <form method="GET" action="{{ route('panel.online_listings.prices') }}" class="flex flex-wrap items-center gap-2 mb-4" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('listing_bulk.prices.search') }}" class="input w-full sm:max-w-xs" aria-label="{{ __('ui.search') }}">
        <select name="category" class="input flex-1 sm:flex-none sm:w-48" aria-label="{{ __('online_listings.fields.category_id') }}">
            <option value="">{{ __('items.all_categories') }}</option>
            @foreach ($categories as $id => $label)
                <option value="{{ $id }}" @selected($category === $id)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="status" class="input flex-1 sm:flex-none sm:w-40" aria-label="{{ __('online_listings.fields.status') }}">
            <option value="">{{ __('listing_bulk.prices.any_status') }}</option>
            @foreach (OnlineListing::STATUSES as $key)
                <option value="{{ $key }}" @selected($status === $key)>{{ __('online_listings.options.status.'.$key) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && $category === '' && $status === null ? __('listing_bulk.prices.none') : __('ui.no_match') }}</p>
    @else
        <fieldset class="card !p-4 mb-4 flex flex-wrap items-end gap-3" data-percent hidden>
            <legend class="sr-only">{{ __('listing_bulk.prices.percent_title') }}</legend>
            <div>
                <label for="percent" class="label">{{ __('listing_bulk.prices.percent') }}</label>
                <input id="percent" type="text" inputmode="decimal" autocomplete="off" class="input w-28" data-percent-value>
            </div>
            <button type="button" class="btn-secondary" data-percent-way="1">{{ __('listing_bulk.prices.raise') }}</button>
            <button type="button" class="btn-secondary" data-percent-way="-1">{{ __('listing_bulk.prices.lower') }}</button>
            <label class="inline-flex items-center gap-2 text-sm pb-2"><input type="checkbox" checked data-percent-whole> {{ __('listing_bulk.prices.whole') }}</label>
            <p class="help w-full !mt-0">{{ __('listing_bulk.prices.percent_help') }}</p>
        </fieldset>

        <form method="POST" action="{{ route('panel.online_listings.prices_update') }}" novalidate>
            @csrf
            @method('PUT')
            @error('rows')<p class="error mb-2">{{ $message }}</p>@enderror

            <ul class="space-y-3">
                @foreach ($rows as $variant)
                    @php
                        $id = (string) $variant->id;
                        $cell = $cells[$id];
                        $mode = (string) old("rows.$id.mode", $cell['mode']);
                        $listing = $variant->listing;
                    @endphp
                    <li class="card !p-4" data-row id="row_{{ $id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $listing->title() }}</p>
                                <p class="text-xs text-gray-500">{{ $variant->title() }} · {{ __('listing_bulk.prices.per', ['unit' => $variant->unitLabel()]) }} · {{ __('listing_bulk.prices.free', ['qty' => $cell['free']]) }}</p>
                            </div>
                            <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-700' => $listing->isOnSale(), 'bg-gray-100 text-gray-700' => ! $listing->isOnSale()])>{{ $listing->holdLabel() ?? $listing->statusLabel() }}</span>
                        </div>

                        <div class="mt-3 grid gap-3 sm:grid-cols-3 items-start">
                            <x-form.number name="rows[{{ $id }}][price]" id="price_{{ $id }}" :label="__('listing_bulk.prices.price_label')" :value="$cell['price']"
                                :placeholder="$cell['product_price'] === '' ? __('listing_bulk.add.no_price') : Display::number($cell['product_price'])" data-price data-own="{{ $cell['product_price'] }}" />
                            @allowed('core.inventory.online.update')
                            <div>
                                <label for="mode_{{ $id }}" class="label">{{ __('listing_bulk.prices.mode') }}</label>
                                <select id="mode_{{ $id }}" name="rows[{{ $id }}][mode]" @class(['input', 'input-error' => $errors->has("rows.$id.mode")]) data-mode>
                                    @foreach ($modes as $key => $label)
                                        <option value="{{ $key }}" @selected($mode === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error("rows.$id.mode")<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <div data-for="fixed" @class(['hidden' => $mode !== OnlineMath::FIXED])>
                                    <x-form.number name="rows[{{ $id }}][online_qty]" id="qty_{{ $id }}" :label="__('listing_bulk.prices.qty_label', ['unit' => $variant->unitLabel()])" :value="$cell['qty']" :decimals="3" />
                                </div>
                                <div data-for="shared" @class(['hidden' => $mode !== OnlineMath::SHARED])>
                                    <x-form.number name="rows[{{ $id }}][safety]" id="safety_{{ $id }}" :label="__('listing_bulk.prices.safety_label', ['unit' => $variant->unitLabel()])" :value="$cell['safety']" :decimals="3" />
                                </div>
                                {{-- A refusal of the quantity is seen even when another way is chosen. --}}
                                @if ($mode !== OnlineMath::FIXED) @error("rows.$id.online_qty")<p class="error">{{ $message }}</p>@enderror @endif
                            </div>
                            <input type="hidden" name="rows[{{ $id }}][was_mode]" value="{{ $cell['mode'] }}">
                            <input type="hidden" name="rows[{{ $id }}][was_qty]" value="{{ $cell['qty'] }}">
                            <input type="hidden" name="rows[{{ $id }}][was_safety]" value="{{ $cell['safety'] }}">
                            @else
                            <p class="text-sm text-gray-600 sm:pt-8">{{ __('listing_bulk.prices.online_now', ['qty' => $cell['online']]) }}</p>
                            @endallowed
                        </div>
                        <input type="hidden" name="rows[{{ $id }}][was_price]" value="{{ $cell['price'] }}">
                    </li>
                @endforeach
            </ul>

            <div class="mt-4 flex flex-wrap items-center gap-3">
                <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                <span class="text-sm text-gray-500">{{ __('listing_bulk.prices.save_help') }}</span>
            </div>
        </form>

        <div class="mt-4">{{ $rows->links() }}</div>

        <script>
            (() => {
                // The number that goes with the choice in the row.
                document.querySelectorAll('[data-row]').forEach((row) => {
                    const mode = row.querySelector('[data-mode]');
                    if (mode) mode.addEventListener('change', () => row.querySelectorAll('[data-for]').forEach((part) => part.classList.toggle('hidden', part.dataset.for !== mode.value)));
                });

                // Raise or lower every price on the page. Only the boxes are filled in.
                const box = document.querySelector('[data-percent]');
                const bangla = '০১২৩৪৫৬৭৮৯';
                const read = (text) => parseFloat(String(text).replace(/[০-৯]/g, (d) => bangla.indexOf(d)).replace(/[,\s]/g, ''));
                const write = (text) => @json(app()->getLocale() === 'bn') ? text.replace(/\d/g, (d) => bangla[d]) : text;
                box.hidden = false;
                box.querySelectorAll('[data-percent-way]').forEach((button) => button.addEventListener('click', () => {
                    const percent = read(box.querySelector('[data-percent-value]').value);
                    if (! (percent > 0) || (percent >= 100 && button.dataset.percentWay === '-1')) return;
                    const whole = box.querySelector('[data-percent-whole]').checked;
                    document.querySelectorAll('[data-price]').forEach((input) => {
                        const now = read(input.value || input.dataset.own);
                        if (! (now > 0)) return;
                        const paisa = Math.round(now * 100 * (1 + button.dataset.percentWay * percent / 100));
                        const next = whole ? Math.max(1, Math.round(paisa / 100)) : Math.max(1, paisa) / 100;
                        input.value = write(whole ? String(next) : next.toFixed(2));
                    });
                }));
            })();
        </script>
    @endif
</x-layouts.panel>
