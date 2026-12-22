{{--
    M15.05, M15.04 One product of the form: what, unit, price, order rule,
    online quantity, wholesale prices. Needs: $i (its number in the form),
    $row, $n (shown number), $items, $products, $mayStock. Added by hand
    (batch 12).
--}}
@php
    use App\Modules\Listings\Support\ListingSettings;
    use App\Modules\OnlineStock\Support\OnlineMath;
    use App\Support\Display;

    $f = fn (string $field) => "variants[{$i}][{$field}]";
    $e = fn (string $field) => "variants.{$i}.{$field}";
    $itemId = (string) ($row['item_id'] ?? '');
    $product = $products[$itemId] ?? null;
    $unitId = (string) ($row['unit_id'] ?: ($product['base'] ?? ''));
    $mode = (string) ($row['mode'] ?: OnlineMath::OFF);
    $own = $product['units'][$unitId]['price'] ?? null;
    $tiers = (array) ($row['tiers'] ?? []);
    $tierErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, $e('tiers')))->flatten()->unique();
@endphp
<fieldset class="card" data-row="{{ $i }}">
    <div class="mb-2 flex items-center justify-between">
        <legend class="text-sm font-medium text-gray-700" data-line>{{ __('online_listings.rows.line', ['n' => Display::number($n)]) }}</legend>
        <button type="button" class="btn-link !text-red-700 text-sm" data-remove hidden>{{ __('online_listings.rows.remove') }}</button>
    </div>
    @if (filled($row['id'] ?? null))<input type="hidden" name="{{ $f('id') }}" value="{{ $row['id'] }}">@endif

    <div class="grid gap-3 grid-cols-2 sm:grid-cols-4">
        <div class="col-span-2">
            <label for="item_{{ $i }}" class="label">{{ __('online_listings.rows.item_id') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
            <select id="item_{{ $i }}" name="{{ $f('item_id') }}" @class(['input', 'input-error' => $errors->has($e('item_id'))]) data-item>
                <option value="">{{ __('ui.select_one') }}</option>
                @if ($product !== null)
                    <option value="{{ $itemId }}" selected>{{ $items[$itemId] ?? $product['name'] }}</option>
                @else
                    @foreach ($items as $id => $label)<option value="{{ $id }}" @selected($id === $itemId)>{{ $label }}</option>@endforeach
                @endif
            </select>
            <p class="help" data-free>{{ $product === null ? '' : __('online_listings.rows.free', ['qty' => $product['free']]) }}</p>
            @error($e('item_id'))<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="unit_{{ $i }}" class="label">{{ __('online_listings.rows.unit_id') }}</label>
            <select id="unit_{{ $i }}" name="{{ $f('unit_id') }}" @class(['input', 'input-error' => $errors->has($e('unit_id'))]) data-unit>
                @if ($product === null)
                    <option value="">{{ __('online_listings.rows.unit_own') }}</option>
                @else
                    @foreach ($product['units'] as $id => $unit)<option value="{{ $id }}" data-price="{{ $unit['price'] }}" @selected((string) $id === $unitId)>{{ $unit['label'] }}</option>@endforeach
                @endif
            </select>
            @error($e('unit_id'))<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <x-form.number :name="$f('price')" :id="'price_'.$i" :label="__('online_listings.rows.price')" :value="$row['price']" />
            <p class="help" data-own-price>{{ $product === null ? '' : ($own ? __('online_listings.rows.own_price', ['price' => $own]) : __('online_listings.rows.no_own_price')) }}</p>
        </div>
        <div class="col-span-2">
            <x-form.text :name="$f('label')" :id="'label_'.$i" :label="__('online_listings.rows.label')" :value="$row['label']" :help="__('online_listings.rows.label_help')" maxlength="60" />
        </div>
        <p class="help col-span-2 self-center">{{ __('online_listings.rows.price_help') }}</p>
        <x-form.number :name="$f('min_order')" :id="'min_'.$i" :label="__('online_listings.rows.min_order')" :value="$row['min_order']" :decimals="3" />
        <x-form.number :name="$f('order_step')" :id="'step_'.$i" :label="__('online_listings.rows.order_step')" :value="$row['order_step']" :decimals="3" />
        <x-form.number :name="$f('max_order')" :id="'max_'.$i" :label="__('online_listings.rows.max_order')" :value="$row['max_order']" :decimals="3" />
    </div>

    @if ($mayStock)
        <div class="mt-3 grid gap-3 grid-cols-2 sm:grid-cols-4">
            <div class="col-span-2">
                <label for="mode_{{ $i }}" class="label">{{ __('online_listings.rows.mode') }}</label>
                <select id="mode_{{ $i }}" name="{{ $f('mode') }}" @class(['input', 'input-error' => $errors->has($e('mode'))]) data-mode>
                    @foreach ((array) __('online_allotments.options.mode') as $key => $label)<option value="{{ $key }}" @selected($mode === $key)>{{ $label }}</option>@endforeach
                </select>
                @error($e('mode'))<p class="error">{{ $message }}</p>@enderror
            </div>
            <div data-for="fixed" @class(['col-span-2', 'hidden' => $mode !== OnlineMath::FIXED])>
                <x-form.number :name="$f('online_qty')" :id="'qty_'.$i" :label="__('online_listings.rows.online_qty')" :value="$row['online_qty']" :decimals="3" />
            </div>
            <div data-for="shared" @class(['col-span-2', 'hidden' => $mode !== OnlineMath::SHARED])>
                <x-form.number :name="$f('safety')" :id="'safety_'.$i" :label="__('online_listings.rows.safety')" :value="$row['safety']" :decimals="3" />
            </div>
        </div>
        @if ($mode !== OnlineMath::FIXED) @error($e('online_qty'))<p class="error">{{ $message }}</p>@enderror @endif
    @endif

    <details class="mt-3" @if ($tiers !== [] || $tierErrors->isNotEmpty()) open @endif>
        <summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('online_listings.rows.tiers') }}</summary>
        <p class="help">{{ __('online_listings.rows.tiers_help') }}</p>
        <div class="mt-2 grid max-w-md grid-cols-2 gap-2 text-sm">
            <span class="text-gray-600">{{ __('online_listings.rows.tier_qty') }}</span><span class="text-gray-600">{{ __('online_listings.rows.tier_price') }}</span>
            @for ($t = 0; $t < (int) ListingSettings::get('max_tiers'); $t++)
                @foreach (['min_qty' => 'tier_qty', 'price' => 'tier_price'] as $key => $word)
                    <input type="text" inputmode="decimal" autocomplete="off" name="variants[{{ $i }}][tiers][{{ $t }}][{{ $key }}]" value="{{ old("variants.{$i}.tiers.{$t}.{$key}", Display::number($tiers[$t][$key] ?? null)) }}"
                           aria-label="{{ __('online_listings.rows.'.$word) }} {{ Display::number($t + 1) }}" @class(['input', 'input-error' => $errors->has($e("tiers.{$t}.{$key}"))])>
                @endforeach
            @endfor
        </div>
        @foreach ($tierErrors as $message)<p class="error">{{ $message }}</p>@endforeach
    </details>
</fieldset>
