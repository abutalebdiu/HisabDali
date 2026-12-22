{{-- M16.05 Quantity and price of each line, for the seller's answer or the buyer's other price. Needs $offer, $side; $products (row id => name) for things in words. Added by hand (batch 17). --}}
@foreach ($offer->lines->when($side === 'buyer', fn ($c) => $c->where('can_give', true)) as $line)
    @php $name = 'lines['.$line->id.']'; $key = 'lines.'.$line->id; @endphp
    <fieldset class="rounded-xl border border-gray-200 p-4">
        <legend class="px-1 text-sm font-medium">{{ $line->name }}</legend>
        @if ($side === 'seller' && $offer->kind === 'quote')
            <label class="mb-3 flex items-center gap-2 text-sm"><input type="hidden" name="{{ $name }}[give]" value="0"><input type="checkbox" name="{{ $name }}[give]" value="1" class="h-4 w-4 rounded border-gray-300 text-emerald-600" @checked((bool) old($key.'.give', $line->can_give && $line->online_listing_variant_id !== null))> {{ __('price_offer.panel.can_give') }}</label>
        @else
            <input type="hidden" name="{{ $name }}[give]" value="1">
        @endif
        <div class="grid gap-3 sm:grid-cols-2">
            @if ($line->online_listing_variant_id === null)
                <div class="sm:col-span-2"><x-form.select :name="$name.'[variant_id]'" :label="__('price_offer.panel.which')" :options="$products" :help="__('price_offer.panel.which_help')" /></div>
            @endif
            <x-form.number :name="$name.'[qty]'" :label="__('price_offer.fields.qty').($line->unit_label ? ' ('.$line->unit_label.')' : '')" :value="$line->plainQty()" :decimals="3" required />
            <x-form.number :name="$name.'[rate]'" :label="__('price_offer.fields.rate')" :value="$line->rate_paisa === null ? null : App\Modules\Ledger\Support\Money::toTaka($line->rate_paisa)" required />
        </div>
    </fieldset>
@endforeach
@error('lines')<p class="error">{{ $message }}</p>@enderror
