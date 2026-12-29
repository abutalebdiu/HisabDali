{{-- M78.02, M78.04 The bill of a visit: fees by the list, other work, medicine out of the stock, less, money. Works without javascript; the script only adds up. Needs what VetBillController::create gives. Added by hand (batch 45). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $taka = fn (?int $paisa) => $paisa === null ? null : ($paisa === 0 ? '0' : rtrim(rtrim(Money::toTaka($paisa), '0'), '.')); $n = 0; $g = 0; $unset = collect($plan['fees'])->contains(fn ($f) => $f['paisa'] === null);
@endphp
<x-layouts.panel :title="__('vet_visits.bill.title', ['visit' => $visit->label()])">
    <a href="{{ route('panel.vet_visits.show', $visit) }}" class="btn-link !px-0">← {{ $visit->label() }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('vet_visits.bill.title', ['visit' => $visit->label()]) }}</h1>
    <p class="mb-4 text-gray-700">{{ $visit->party?->name }} · {{ $visit->animalNames() }}@if ($owes > 0) · <span class="text-amber-800">{{ __('vet_visits.bill.owes', ['sum' => Money::show($owes)]) }}</span>@endif</p>
    <form method="POST" action="{{ route('panel.vet_visits.bill.store', $visit) }}" class="max-w-3xl space-y-4" novalidate data-bill>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error">{{ $message }}</p>@enderror @error('items')<p class="error">{{ $message }}</p>@enderror
        <section class="card"><h2 class="mb-2 font-semibold">{{ __('vet_visits.bill.fees') }}</h2>
            @foreach ($plan['fees'] as $fee)
                <div class="mb-3" data-row><input type="hidden" name="fees[{{ $n }}][kind]" value="{{ $fee['kind'] }}"><p class="mb-1 font-medium">{{ $fee['name'] }}</p>
                    <div class="grid grid-cols-2 gap-3"><x-form.number :name="'fees['.$n.'][qty]'" :label="__('vet_visits.fields.qty')" :value="$fee['qty']" :decimals="1" data-qty="1" /><x-form.number :name="'fees['.$n.'][rate]'" :label="__('vet_visits.fields.rate')" :value="$taka($fee['paisa'])" data-rate="1" /></div>@if ($fee['paisa'] === null)<p class="help">{{ __('vet_visits.bill.not_set') }}@allowed('health.vet.fee.manage') <a href="{{ route('panel.vet_fees.create', ['kind' => $fee['kind']]) }}" class="underline">{{ __('vet_visits.bill.set_fee') }}</a>@endallowed</p>@endif</div>
                @php $n++; @endphp
            @endforeach
            <h3 class="mt-4 font-medium">{{ __('vet_visits.bill.work') }}</h3>@if ($plan['work'] !== [])<p class="help mb-2">{{ __('vet_visits.bill.work_help') }}</p>@endif
            @foreach ($plan['work'] as $work)
                <div class="mb-2 grid grid-cols-[1fr_5rem_7rem] items-end gap-2" data-row><p class="pb-2">{{ $work['name'] }}</p><input type="hidden" name="fees[{{ $n }}][kind]" value="work"><input type="hidden" name="fees[{{ $n }}][name]" value="{{ $work['name'] }}"><x-form.number :name="'fees['.$n.'][qty]'" :label="__('vet_visits.fields.qty')" :decimals="1" data-qty="1" /><x-form.number :name="'fees['.$n.'][rate]'" :label="__('vet_visits.fields.rate')" :value="$taka($work['paisa'])" data-rate="1" /></div>
                @php $n++; @endphp
            @endforeach
            <div class="mb-2 grid grid-cols-[1fr_5rem_7rem] items-end gap-2" data-row><input type="hidden" name="fees[{{ $n }}][kind]" value="work"><x-form.text :name="'fees['.$n.'][name]'" :label="__('vet_visits.bill.own_work')" maxlength="80" /><x-form.number :name="'fees['.$n.'][qty]'" :label="__('vet_visits.fields.qty')" value="1" :decimals="1" data-qty="1" /><x-form.number :name="'fees['.$n.'][rate]'" :label="__('vet_visits.fields.rate')" data-rate="1" /></div>
        </section>
        <section class="card"><h2 class="mb-1 font-semibold">{{ __('vet_visits.bill.goods') }}</h2><p class="help mb-3">{{ __('vet_visits.bill.goods_help') }}</p>
            @foreach ($plan['goods'] as $row)
                <div class="mb-3" data-row><p class="font-medium">{{ $row['name'] }}</p><p class="help mb-1">{{ __($row['vaccine_id'] ? 'vet_visits.bill.vaccine' : 'vet_visits.bill.advised') }}</p>
                    <input type="hidden" name="goods[{{ $g }}][item_id]" value="{{ $row['item']->getKey() }}"><input type="hidden" name="goods[{{ $g }}][advised]" value="1">@if ($row['vaccine_id'])<input type="hidden" name="goods[{{ $g }}][vaccine_id]" value="{{ $row['vaccine_id'] }}">@endif @if ($row['lot_id'])<input type="hidden" name="goods[{{ $g }}][lot_id]" value="{{ $row['lot_id'] }}">@endif
                    <div class="grid grid-cols-2 gap-3"><x-form.number :name="'goods['.$g.'][qty]'" :label="__('vet_visits.fields.qty').' ('.$row['item']->unitSymbol().')'" :value="$row['qty']" :decimals="3" data-qty="1" /><x-form.number :name="'goods['.$g.'][rate]'" :label="__('vet_visits.fields.rate')" :value="$taka($row['paisa'])" data-rate="1" /></div></div>
                @php $g++; @endphp
            @endforeach
            @for ($i = 0; $i < 4; $i++, $g++)
                <div class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-[1fr_6rem_8rem]" data-row><div class="col-span-2 sm:col-span-1"><x-form.select :name="'goods['.$g.'][item_id]'" :label="__('vet_visits.fields.goods')" :options="$goods" /></div><x-form.number :name="'goods['.$g.'][qty]'" :label="__('vet_visits.fields.qty')" :decimals="3" data-qty="1" /><x-form.number :name="'goods['.$g.'][rate]'" :label="__('vet_visits.fields.rate')" data-rate="1" /></div>
            @endfor
        </section>
        <section class="card">
            <details @if (filled(old('discount_value')) || $errors->has('discount_value')) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('vet_visits.bill.less') }}</summary><div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="discount_value" :label="__('vet_visits.fields.discount_value')" data-less="1" /><x-form.select name="discount_type" :label="__('vet_visits.fields.discount_type')" :options="__('vet_visits.discount_types')" value="amount" /></div></details>
            @if ($vat)<p class="mt-3 text-sm text-gray-700">{{ __('vet_visits.bill.vat') }}</p>@else<p class="mt-3 hidden justify-between gap-3 text-lg font-semibold" data-sum><span>{{ __('vet_visits.bill.total') }}</span><span data-total></span></p>@endif
            <fieldset class="mt-3"><legend class="label">{{ __('vet_visits.fields.pay') }}</legend>@foreach (__('vet_visits.pays') as $key => $text)<label class="flex items-center gap-2 py-1"><input type="radio" name="pay" value="{{ $key }}" class="h-5 w-5" @checked((is_string(old('pay')) ? old('pay') : 'now') === $key)> {{ $text }}</label>@endforeach</fieldset>
            <div class="mt-3 grid grid-cols-2 gap-3"><x-form.number name="amount" :label="__('vet_visits.fields.amount')" /><x-form.select name="account_id" :label="__('vet_visits.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            <details class="mt-3" @if ($errors->has('day')) open @endif><summary class="cursor-pointer text-sm text-gray-700">{{ __('vet_visits.bill.day') }}</summary><div class="mt-2 max-w-xs"><x-form.date name="day" :label="__('vet_visits.bill.day')" :value="$today" /></div></details>
            @error('override_reason')<div class="mt-2"><x-form.text name="override_reason" :label="__('vet_visits.fields.override_reason')" maxlength="200" /></div>@enderror
        </section>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('vet_visits.bill.save') }}</button>
    </form>
    @unless ($vat)
    <script>
        (() => {
            // Only a help: the bill is reckoned again when it is saved.
            const box = document.querySelector('[data-bill]'), line = box.querySelector('[data-sum]'), bangla = '০১২৩৪৫৬৭৮৯', en = @js(app()->getLocale() === 'en');
            const num = (el) => parseFloat((el?.value || '').replace(/[০-৯]/g, (d) => bangla.indexOf(d)).replace(/[^0-9.]/g, '')) || 0;
            const add = () => {
                let sum = 0;
                box.querySelectorAll('[data-row]').forEach((row) => { sum += Math.round(num(row.querySelector('[data-qty]')) * num(row.querySelector('[data-rate]')) * 100) / 100; });
                const less = num(box.querySelector('[data-less]'));
                sum -= box.querySelector('[name=discount_type]').value === 'percent' ? sum * less / 100 : less;
                const text = '৳' + Math.max(0, sum).toLocaleString('en-IN', { maximumFractionDigits: 2 });
                line.querySelector('[data-total]').textContent = en ? text : text.replace(/[0-9]/g, (d) => bangla[d]);
            };
            line.classList.remove('hidden'); line.classList.add('flex'); box.addEventListener('input', add); box.addEventListener('change', add); add();
        })();
    </script>
    @endunless
</x-layouts.panel>
