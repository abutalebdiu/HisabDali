{{-- M50.02 Which flats, and how the sum of each is worked out: for the monthly charge and for a single due. Needs $rows (ChargeList::rows), $ways, $way, $words (lang part: rates or levies), $sums (charge, rate as taka). Added by hand (batch 31). --}}
@php
    use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display;
    $way = (string) old('way', $way ?: 'equal'); $picked = old('way') === null ? null : (array) old('pick', []);
@endphp
<fieldset class="card space-y-3"><legend class="font-semibold">{{ __('flat_charges.fields.way') }}</legend>
    @foreach ($ways as $key => $name)<label class="flex items-center gap-2"><input type="radio" name="way" value="{{ $key }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($way === $key)> {{ $name }}</label>@endforeach
    @error('way')<p class="error" role="alert">{{ $message }}</p>@enderror
    <div class="grid gap-4 sm:grid-cols-2"><div data-way="equal"><x-form.number name="charge" :label="__($words.'.charge') === $words.'.charge' ? __('flat_charges.fields.charge') : __($words.'.charge')" :value="$sums['charge']" /></div><div data-way="size"><x-form.number name="rate" :label="__($words.'.rate') === $words.'.rate' ? __('flat_charges.fields.rate') : __($words.'.rate')" :value="$sums['rate']" /></div></div>
    <p class="help" data-way="own">{{ __('flat_charges.rates.own_help') }}</p>
</fieldset>
<fieldset class="card"><legend class="font-semibold">{{ __('flat_charges.fields.pick') }}</legend>
    @error('pick')<p class="alert-error mb-2" role="alert">{{ $message }}</p>@enderror
    <label class="mb-2 flex items-center gap-2 text-sm" data-all hidden><input type="checkbox" class="h-5 w-5 rounded border-gray-300 text-emerald-600" checked> {{ __('flat_charges.all_flats') }}</label>
    <ul class="divide-y divide-gray-100">
        @foreach ($rows as $r)
            <li class="flex flex-wrap items-center gap-3 py-2"><label class="flex min-w-0 flex-1 items-center gap-3"><input type="checkbox" name="pick[]" value="{{ $r->id }}" class="h-6 w-6 rounded border-gray-300 text-emerald-600" @checked($picked === null || in_array($r->id, $picked, true))>
                <span class="min-w-0"><strong>{{ $r->flat->label() }}</strong><span class="block text-xs text-gray-600">{{ $r->flat->sq_ft ? __('flats.size', ['n' => Display::number($r->flat->sq_ft)]) : __('flat_charges.rates.no_size') }}@if ($words === 'flat_charges.rates' && $r->charge !== null) · {{ __('flat_charges.rates.now', ['sum' => SheetList::sum($r->charge)]) }}@if ($r->reserve) + {{ SheetList::sum($r->reserve) }}@endif @endif</span></span></label>
                <span data-way="own"><input type="text" inputmode="decimal" autocomplete="off" name="own[{{ $r->id }}]" value="{{ old('own.'.$r->id) }}" class="input w-28 text-right" aria-label="{{ __('flat_charges.rates.own_of', ['flat' => $r->flat->label()]) }}" placeholder="{{ __('flat_charges.fields.sum') }}"></span>
                @error('own.'.$r->id)<p class="error w-full" role="alert">{{ $message }}</p>@enderror</li>
        @endforeach
    </ul>
</fieldset>
<script>
    // Without javascript every box is there and only the ones of the chosen way count.
    (() => {
        const form = document.currentScript.closest('form'), all = form.querySelector('[data-all]'), boxes = [...form.querySelectorAll('input[name="pick[]"]')];
        const show = () => { const way = form.querySelector('input[name="way"]:checked')?.value; form.querySelectorAll('[data-way]').forEach((el) => { el.hidden = el.dataset.way !== way; }); };
        form.querySelectorAll('input[name="way"]').forEach((el) => el.addEventListener('change', show)); show();
        const tick = all.querySelector('input'); all.hidden = false; tick.checked = boxes.every((b) => b.checked);
        tick.addEventListener('change', () => boxes.forEach((b) => { b.checked = tick.checked; }));
        form.addEventListener('change', () => { tick.checked = boxes.every((b) => b.checked); });
    })();
</script>
