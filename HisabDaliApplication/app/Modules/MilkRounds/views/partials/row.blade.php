{{-- M58.05 One customer of a round. Needs $id, $row, $typed, $manages, $sees, $may, $written, $time. Added by hand (batch 36). --}}
@php use App\Modules\DairyMilk\Support\MilkSheet; use App\Modules\Ledger\Support\Money; use App\Support\Display; $c = $row['customer']; $name = $c->party->name; $open = $may && ! $row['billed']; @endphp
<li class="py-3">
    <div class="flex items-center gap-3">
        <label for="milk_{{ $id }}" class="min-w-0 flex-1"><span class="block text-lg font-semibold">{{ $name }}</span>
            <span class="block text-sm text-gray-500">{{ implode(' · ', array_filter([$c->kind === 'house' ? null : __('milk_customers.options.kind.'.$c->kind), __('milk_rounds.usual', ['n' => Display::quantity($row['usual'])]), $row['price'] !== null ? __('milk_rounds.per_litre', ['sum' => Money::show($row['price'])]) : null])) }}</span>
            @if ($row['paused'])<span class="block text-sm text-amber-800">{{ __('milk_rounds.paused') }}</span>@endif
            @if ($written && $row['now'] === null && $open)<span class="block text-sm text-amber-800">{{ __('milk_rounds.not_yet') }}</span>@endif
            @if ($row['billed'])<span class="block text-sm text-gray-600">{{ __('milk_rounds.billed') }}</span>@endif
            @if ($c->note)<span class="block text-sm text-gray-600">{{ $c->note }}</span>@endif
        </label>
        @if ($open)
            <input type="hidden" name="was[{{ $id }}]" value="{{ $row['now'] === null ? '' : MilkSheet::plain($row['now']) }}">
            <input id="milk_{{ $id }}" name="milk[{{ $id }}]" type="text" inputmode="decimal" autocomplete="off" maxlength="8" value="{{ Display::digits((string) $typed['milk'][$id]) }}" class="input !w-28 !py-3 text-center !text-2xl font-semibold" data-litre @error('milk.'.$id) aria-invalid="true" @enderror>
        @else<strong class="text-xl">{{ $row['now'] === null ? '–' : __('dairy_milk.litre', ['n' => Display::quantity($row['now'])]) }}</strong>@endif
    </div>
    @error('milk.'.$id)<p class="error">{{ $message }}</p>@enderror
    @if ($manages && $open)
        <details class="mt-1" @if ($typed['price'][$id] || $errors->has('price.'.$id) || $errors->has('price_note.'.$id)) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('milk_rounds.price') }}</summary>
            <div class="mt-2 grid grid-cols-2 gap-2">
                <input type="hidden" name="price_was[{{ $id }}]" value="{{ $row['typed'] === null ? '' : Money::toTaka($row['typed']) }}"><input type="hidden" name="price_note_was[{{ $id }}]" value="{{ $row['note'] }}">
                <div><label for="price_{{ $id }}" class="label">{{ __('milk_rounds.fields.price') }}</label><input id="price_{{ $id }}" name="price[{{ $id }}]" type="text" inputmode="decimal" autocomplete="off" maxlength="10" value="{{ Display::digits((string) $typed['price'][$id]) }}" class="input">@error('price.'.$id)<p class="error">{{ $message }}</p>@enderror</div>
                <div><label for="price_note_{{ $id }}" class="label">{{ __('milk_rounds.fields.price_note') }}</label><input id="price_note_{{ $id }}" name="price_note[{{ $id }}]" type="text" maxlength="60" value="{{ $typed['note'][$id] }}" class="input">@error('price_note.'.$id)<p class="error">{{ $message }}</p>@enderror</div>
            </div><p class="help">{{ __('milk_rounds.price_help') }}</p></details>
    @elseif ($sees && $row['typed'] !== null)<p class="mt-1 text-sm text-gray-600">{{ __('milk_rounds.own_price', ['sum' => Money::show($row['typed'])]) }}@if ($row['note']) ({{ $row['note'] }})@endif</p>@endif
</li>
