{{--
    M85.04 The slip of the arotdar: kilos and rate of each kind, his commission,
    what else he took off, what he paid. Works without javascript; the script
    only shows what is left. Needs $sale, $left, $pct, $payments, $payment,
    $today, $formKey. Added by hand (batch 47).
--}}
@php
    use App\Modules\FishSales\Support\FishSaleSettings; use App\Modules\FishSales\Support\FishWords; use App\Modules\FishSales\Support\Water; use App\Modules\LivestockBooks\Models\LivestockTrade; use App\Support\Display;
    $open = $sale->rows->filter(fn ($r) => ($left[(string) $r->id] ?? 0) > 0); $by = old('commission_by', 'pct');
@endphp
<x-layouts.panel :title="__('fish_sales.slip.title')">
    <a href="{{ route('panel.fish_sales.show', $sale) }}" class="btn-link !px-0">← {{ __('fish_sales.number', ['n' => $sale->number()]) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('fish_sales.slip.title') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([$sale->party?->name, __('fish_sales.sent_on', ['day' => Display::date($sale->done_on)]), FishWords::kg(array_sum($left))])) }}</p>
    <form method="POST" action="{{ route('panel.fish_sales.slips.store', $sale) }}" class="max-w-3xl space-y-4" novalidate data-slip data-maund="{{ (int) FishSaleSettings::get('maund_kg') }}">
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form_key', 'form', 'rows', 'party_id'] as $bag)@error($bag)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card space-y-3" aria-label="{{ __('fish_sales.slip.rows') }}">
            <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="sold_on" :label="__('fish_sales.fields.sold_on')" :value="$today" :min="$sale->done_on->toDateString()" :max="$today" required /><x-form.text name="slip_no" :label="__('fish_sales.fields.slip_no')" maxlength="40" /></div>
            <p class="help">{{ __('fish_sales.help.slip_rows') }}</p>
            @foreach ($open as $r)
                <fieldset class="rounded-lg border border-gray-200 p-3" data-row><legend class="px-1 text-sm font-medium">{{ FishWords::fish($r) }} <span class="font-normal text-gray-600">({{ Water::name($r->batch) }}, {{ FishWords::kg($left[(string) $r->id]) }})</span></legend>
                    <div class="grid grid-cols-3 gap-3">
                        <x-form.number :name="'rows['.$r->id.'][kg]'" :label="__('fish_sales.fields.kg')" :value="$left[(string) $r->id]" class="text-lg" />
                        <x-form.number :name="'rows['.$r->id.'][rate]'" :label="__('fish_sales.fields.rate')" class="text-lg" />
                        <div><label for="rate_by_{{ $loop->index }}" class="label">{{ __('fish_sales.fields.rate_by') }}</label><select id="rate_by_{{ $loop->index }}" name="rows[{{ $r->id }}][rate_by]" class="input">@foreach (['kg', 'maund', 'all'] as $b)<option value="{{ $b }}" @selected(old('rows.'.$r->id.'.rate_by', 'kg') === $b)>{{ __('fish_sales.rate_by.'.$b) }}</option>@endforeach</select></div>
                    </div>
                </fieldset>
            @endforeach
            <x-form.number name="total" :label="__('fish_sales.fields.total')" :help="__('fish_sales.help.slip_total')" />
            @if ($errors->has('more_ok') || old('more_ok'))<div class="rounded-lg border border-amber-300 p-3 text-sm"><p class="error" role="alert">{{ $errors->first('more_ok') }}</p><label class="mt-2 flex items-start gap-2"><input type="checkbox" name="more_ok" value="1" class="mt-0.5 h-5 w-5" @checked(old('more_ok'))> {{ __('fish_sales.fields.more_kg_ok') }}</label></div>@endif
        </section>
        <section class="card space-y-3" aria-label="{{ __('fish_sales.slip.off') }}"><h2 class="font-semibold">{{ __('fish_sales.slip.off') }}</h2>
            <div class="grid grid-cols-2 gap-3">
                <x-form.number name="commission" :label="__('fish_sales.fields.commission')" :value="$pct" :help="$pct === null ? null : __('fish_sales.help.commission')" class="text-lg" />
                <div><label for="commission_by" class="label">{{ __('fish_sales.fields.commission_by') }}</label><select id="commission_by" name="commission_by" class="input"><option value="pct" @selected($by === 'pct')>{{ __('fish_sales.commission_by.pct') }}</option><option value="sum" @selected($by === 'sum')>{{ __('fish_sales.commission_by.sum') }}</option></select>@error('commission_by')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                @foreach (LivestockTrade::KEPT as $part)<x-form.number :name="'kept['.$part.']'" :label="__('livestock_books.kept.'.$part)" data-kept />@endforeach
                <x-form.text name="kept_note" :label="__('fish_sales.fields.kept_note')" maxlength="120" />
            </div>
            <p class="hidden font-semibold" data-net data-word="{{ __('fish_sales.slip.net') }}" aria-live="polite"></p>
        </section>
        <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ __('fish_sales.slip.paid') }}</legend>
            <div class="clear-both flex flex-wrap gap-2 text-sm">@foreach (['now', 'part', 'due'] as $pay)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="pay" value="{{ $pay }}" class="h-5 w-5" @checked(old('pay', 'now') === $pay)> {{ __('fish_sales.pays.'.$pay) }}</label>@endforeach</div>@error('pay')<p class="error">{{ $message }}</p>@enderror
            <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="paid" :label="__('fish_sales.fields.paid')" /><x-form.select name="payment_account_id" :label="__('fish_sales.fields.payment_account_id')" :options="$payments" :value="$payment" /></div>
            <p class="help">{{ __('fish_sales.help.rest') }}</p>
        </fieldset>
        <section class="card space-y-3">
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="more_to_come" value="1" class="mt-0.5 h-5 w-5" @checked(old('more_to_come'))> <span>{{ __('fish_sales.fields.more_to_come') }}<span class="block text-gray-600">{{ __('fish_sales.help.last') }}</span></span></label>
            <x-form.text name="note" :label="__('fish_sales.fields.note')" maxlength="300" />
        </section>
        <button type="submit" class="btn-primary w-full justify-center text-lg sm:w-auto">{{ __('fish_sales.slip.save') }}</button>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-slip]'), out = form?.querySelector('[data-net]');
            if (!out) return;
            const n = (el) => el ? parseFloat(el.value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0 : 0, maund = parseInt(form.dataset.maund, 10);
            const taka = (x) => '৳' + x.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
            const show = () => {
                let sum = 0;
                form.querySelectorAll('[data-row]').forEach((row) => {
                    const f = (k) => row.querySelector('[name$="[' + k + ']"]'), by = f('rate_by').value;
                    sum += by === 'all' ? n(f('rate')) : n(f('rate')) * n(f('kg')) / (by === 'maund' ? maund : 1);
                });
                sum = sum || n(form.elements.total);
                const c = n(form.elements.commission), net = sum - (form.elements.commission_by.value === 'pct' ? sum * c / 100 : c) - [...form.querySelectorAll('[data-kept]')].reduce((s, el) => s + n(el), 0);
                out.classList.toggle('hidden', !(sum > 0));
                out.textContent = taka(sum) + ' · ' + out.dataset.word + ': ' + taka(net);
            };
            form.addEventListener('input', show); form.addEventListener('change', show); show();
        })();
    </script>
</x-layouts.panel>
