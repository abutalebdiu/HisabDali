{{-- M46.04 One item with boxes: packs, the rest, of which spoilt. Needs $i, $r (item, now, packs, rest, spoilt, words). Added by hand (batch 29). --}}
@php
    use App\Modules\PressStock\Support\PackQty; use App\Support\Display;
    $item = $r['item']; $id = (string) $item->getKey(); $pack = PackQty::pack($item) > 0; $val = fn (string $k, $start) => old("rows.$i.$k", $start === '' || $start === 0 || $start === null ? '' : Display::number($start)); $spoiltOpen = filled($val('spoilt', $r['spoilt'])) || $errors->has("rows.$i.spoilt") || $errors->has("rows.$i.spoilt_words");
@endphp
<li class="py-3"><input type="hidden" name="rows[{{ $i }}][item_id]" value="{{ $id }}">
    <p class="font-medium">{{ $item->name }}</p><p @class(['text-sm', 'text-gray-600' => $r['now'] > 0, 'text-red-700' => $r['now'] <= 0])>{{ __('press_stock.form.there', ['qty' => PackQty::text($item, $r['now'])]) }}</p>
    <div class="mt-1 flex flex-wrap items-center gap-2">
        @if ($pack)<label class="flex items-center gap-1"><input type="text" name="rows[{{ $i }}][packs]" value="{{ $val('packs', $r['packs']) }}" inputmode="numeric" autocomplete="off" @class(['input !w-20 text-right text-lg', 'input-error' => $errors->has("rows.$i.packs")])><span>{{ $item->packSymbol() }}</span></label>@endif
        <label class="flex items-center gap-1"><input type="text" name="rows[{{ $i }}][qty]" value="{{ $val('qty', $r['rest']) }}" inputmode="decimal" autocomplete="off" @class(['input !w-24 text-right text-lg', 'input-error' => $errors->has("rows.$i.qty")])><span>{{ $item->unitSymbol() }}</span></label>
    </div>
    @foreach (['item_id', 'packs', 'qty'] as $field)@error("rows.$i.$field")<p class="error">{{ $message }}</p>@enderror @endforeach
    <details class="mt-1" @if ($spoiltOpen) open @endif><summary class="cursor-pointer text-sm text-emerald-700">{{ __('press_stock.form.spoilt') }}</summary>
        <div class="mt-1 flex flex-wrap items-center gap-2"><label class="flex items-center gap-1"><span class="sr-only">{{ __('press_stock.fields.spoilt') }}</span><input type="text" name="rows[{{ $i }}][spoilt]" value="{{ $val('spoilt', $r['spoilt']) }}" inputmode="decimal" autocomplete="off" class="input !w-24 text-right"><span>{{ $item->unitSymbol() }}</span></label>
            <input type="text" name="rows[{{ $i }}][spoilt_words]" value="{{ old("rows.$i.spoilt_words", $r['words']) }}" maxlength="120" class="input sm:!w-72" placeholder="{{ __('press_stock.form.spoilt_words') }}" aria-label="{{ __('press_stock.fields.spoilt_words') }}"></div>
        <p class="help">{{ __('press_stock.form.spoilt_help') }}</p>@foreach (['spoilt', 'spoilt_words'] as $field)@error("rows.$i.$field")<p class="error">{{ $message }}</p>@enderror @endforeach</details>
</li>
