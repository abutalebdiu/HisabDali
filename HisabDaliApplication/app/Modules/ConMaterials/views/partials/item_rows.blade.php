{{-- M45.04 Every material that is there with one box for a quantity, and its unit. Needs $list (item, text of what is there), $units (item => unit => name). Added by hand (batch 28). --}}
<ul class="divide-y divide-gray-100">
    @foreach ($list as $i => $row)
        @php $id = (string) $row['item']->getKey(); $mine = $units[$id] ?? []; @endphp
        <li class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1 py-2.5">
            <label for="qty_{{ $id }}" class="min-w-0"><span class="block break-words font-medium">{{ $row['item']->name }}</span><span class="block text-sm text-gray-600">{{ $row['text'] }}</span></label>
            <div class="flex items-center gap-2">
                <input type="hidden" name="rows[{{ $i }}][item_id]" value="{{ $id }}">
                <input type="text" id="qty_{{ $id }}" name="rows[{{ $i }}][qty]" value="{{ old('rows.'.$i.'.qty') }}" inputmode="decimal" autocomplete="off" @class(['input !w-24 text-right text-lg', 'input-error' => $errors->has('rows.'.$i.'.qty')])>
                @if (count($mine) > 1)
                    <select name="rows[{{ $i }}][unit_id]" class="input !w-24" aria-label="{{ __('con_materials.fields.unit') }}">@foreach ($mine as $unit => $name)<option value="{{ $unit }}" @selected(old('rows.'.$i.'.unit_id', array_key_first($mine)) === (string) $unit)>{{ $name }}</option>@endforeach</select>
                @else
                    <span class="w-14 text-sm text-gray-700">{{ reset($mine) ?: $row['item']->unitSymbol() }}</span>
                @endif
            </div>
            @foreach (['qty', 'unit_id', 'item_id'] as $field)@error('rows.'.$i.'.'.$field)<p class="error col-span-2 !mt-0">{{ $message }}</p>@enderror @endforeach
        </li>
    @endforeach
</ul>
