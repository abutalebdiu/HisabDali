{{--
    M62.01 Sizes to tick, colours and designs to type, and the grid of what comes of it, for a new good and for more sizes. The button "show
    the grid" sends the form and the grid comes back with it, so it needs no javascript. Needs $start (sizes, colours, designs), $have (keys
    of what the good has already). Written by hand (batch 37).
--}}
@php
    use App\Modules\ClothGoods\Support\ClothGrid; use App\Modules\ClothGoods\Support\ClothSettings; use App\Support\Display;
    $groups = ClothSettings::sizes(); $chips = array_merge([], ...array_values($groups));
    $asked = old('step') !== null;
    $ticked = $asked ? array_filter((array) old('sizes', []), 'is_string') : $start['sizes'];
    $more = implode(', ', array_diff($start['sizes'], $chips));
    $grid = session('cloth_grid') || ($asked && old('shown') !== null) ? ClothGrid::of((array) old()) : null;
    $same = $grid !== null && old('shown') === $grid->mark(); $take = array_filter((array) old('take', []), 'is_string');
@endphp
<section class="card space-y-4">
    <fieldset><legend class="label">{{ __('cloth_goods.fields.sizes') }}</legend>
        @foreach ($groups as $group => $sizes)
            <p class="mb-1 mt-2 text-xs text-gray-600">{{ __('cloth_goods.groups.'.$group) }}</p>
            <div class="flex flex-wrap gap-2">@foreach ($sizes as $size)<label class="cursor-pointer"><input type="checkbox" name="sizes[]" value="{{ $size }}" class="peer sr-only" @checked(in_array($size, $ticked, true))><span class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-gray-300 px-3 text-sm peer-checked:border-emerald-600 peer-checked:bg-emerald-600 peer-checked:text-white peer-focus-visible:ring-2">{{ Display::digits($size) }}</span></label>@endforeach</div>
        @endforeach
        @error('sizes')<p class="error">{{ $message }}</p>@enderror @error('sizes.*')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
    <x-form.text name="sizes_more" :label="__('cloth_goods.fields.sizes_more')" :value="$more" maxlength="300" :help="__('cloth_goods.help.sizes_more')" />
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.text name="colours" :label="__('cloth_goods.fields.colours')" :value="$start['colours']" maxlength="500" :help="__('cloth_goods.help.colours')" />
        <x-form.text name="designs" :label="__('cloth_goods.fields.designs')" :value="$start['designs']" maxlength="300" :help="__('cloth_goods.help.designs')" />
    </div>
    <button type="submit" name="step" value="grid" class="{{ $grid === null ? 'btn-primary' : 'btn-secondary' }}">{{ __('cloth_goods.grid.show') }}</button>
</section>
@if ($grid !== null && ! $errors->hasAny(['sizes_more', 'colours', 'designs']))
    <section class="card space-y-3" id="grid">
        <input type="hidden" name="shown" value="{{ $grid->mark() }}">
        <div><h2 class="font-semibold">{{ __('cloth_goods.grid.title') }}</h2><p class="text-sm text-gray-600">{{ __('cloth_goods.grid.help', ['n' => Display::number(ClothSettings::most())]) }}</p></div>
        @error('take')<p class="error" role="alert">{{ $message }}</p>@enderror
        @foreach ($grid->designs as $design)
            @if ($design !== '')<h3 class="font-medium">{{ $design }}</h3>@endif
            <div class="overflow-x-auto"><table class="text-sm">
                <thead><tr><th class="px-2 py-1 text-left font-medium">{{ __('cloth_goods.columns.size') }}</th>@foreach ($grid->colours as $colour)<th class="px-2 py-1 font-medium">{{ $colour === '' ? __('cloth_goods.grid.make') : $colour }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($grid->sizes as $size)<tr class="border-t border-gray-100"><th class="px-2 py-1 text-left font-medium">{{ $size === '' ? __('cloth_goods.no_size') : Display::digits($size) }}</th>
                    @foreach ($grid->colours as $colour)
                        @php $key = ClothGrid::key($size, $colour, $design); @endphp
                        <td class="px-2 py-1 text-center">@if (in_array($key, $have, true))<span class="text-xs text-gray-600">{{ __('cloth_goods.grid.have') }}</span>@else<label class="inline-flex min-h-11 min-w-11 items-center justify-center"><input type="checkbox" name="take[]" value="{{ $key }}" class="h-5 w-5 accent-emerald-600" @checked(! $same || in_array($key, $take, true)) aria-label="{{ trim($design.' '.$colour.' '.Display::digits($size)) ?: __('cloth_goods.grid.make') }}"></label>@endif</td>
                    @endforeach</tr>@endforeach</tbody></table></div>
        @endforeach
        @if (count($grid->sizes) > 1)
            <details class="border-t border-gray-100 pt-3" @if (array_filter((array) old('size_sell', []))) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('cloth_goods.grid.size_price') }}</summary>
                <div class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">@foreach ($grid->sizes as $i => $size)<x-form.number name="size_sell[{{ $i }}]" :label="Display::digits($size)" :decimals="2" />@endforeach</div></details>
        @endif
        <button type="submit" name="step" value="save" class="btn-primary">{{ __('cloth_goods.grid.save') }}</button>
    </section>
@endif
