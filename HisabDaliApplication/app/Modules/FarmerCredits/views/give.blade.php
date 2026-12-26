{{-- M60.02 "Goods on credit": farmer, batch, goods, carriage, paid now. Works without javascript; the script fills the usual price and shows the sum.
     Needs $farm, $party, $batches, $batch, $choices, $lines, $accounts, $cash, $owed, $formKey, $today, $vet, $mayOver. Added by hand (batch 36). --}}
@php use App\Modules\Ledger\Support\Money; $options = array_map(fn ($c) => $c['name'], $choices); @endphp
<x-layouts.panel :title="__('farmer_credits.buttons.give')">
    <a href="{{ route('panel.farmer_credits.show', $party) }}" class="btn-link !px-0">← {{ $party->name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('farmer_credits.buttons.give') }}: {{ $party->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __($owed < 0 ? 'farmer_credits.ahead' : 'farmer_credits.owed') }}: {{ Money::show(abs($owed)) }}@if ($party->creditLimit()) · {{ __('farmer_credits.give.limit', ['sum' => Money::show($party->creditLimit())]) }}@endif</p>
    @if ($batches === [] || $choices === [])
        <p class="card max-w-2xl text-gray-600">{{ __($batches === [] ? 'farmer_credits.batch.none' : 'farmer_credits.give.no_goods') }}</p>
    @else
        <form method="POST" action="{{ route('panel.farmer_credits.give.store', $party) }}" class="max-w-2xl space-y-4" novalidate data-give>
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @include('expiry_watch::partials.knowingly') {{-- batch 37 (M60.04) --}}
            <section class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="batch_id" :label="__('farmer_credits.give.fields.batch_id')" :options="$batches" :value="$batch" required />
                <x-form.date name="done_on" :label="__('farmer_credits.give.fields.done_on')" :value="$today" :max="$today" required />
            </section>
            <section class="card space-y-4">
                <h2 class="font-semibold">{{ __('farmer_credits.give.goods') }}</h2>
                @error('lines')<p class="error">{{ $message }}</p>@enderror
                @for ($i = 0; $i < $lines; $i++)
                    <div class="grid gap-2 border-b border-gray-100 pb-3 sm:grid-cols-4" data-line>
                        <div class="sm:col-span-2"><x-form.select :name="'lines['.$i.'][what]'" :label="__('farmer_credits.give.fields.what')" :options="$options" /></div>
                        <x-form.number :name="'lines['.$i.'][qty]'" :label="__('farmer_credits.give.fields.qty')" />
                        <x-form.number :name="'lines['.$i.'][rate]'" :label="__('farmer_credits.give.fields.rate')" :decimals="2" />
                    </div>
                @endfor
                <p class="text-xs text-gray-600">{{ __('farmer_credits.give.lots') }} {{ __('farmer_credits.give.usual') }}@if ($vet) {{ __('feed_goods.vet') }}@endif</p>
                <p class="hidden text-lg font-semibold" data-total data-word="{{ __('farmer_credits.give.total') }}" aria-live="polite"></p>
            </section>
            <section class="card grid gap-3 sm:grid-cols-2">
                <x-form.number name="paid" :label="__('farmer_credits.give.fields.paid')" :decimals="2" />
                <x-form.number name="carriage" :label="__('farmer_credits.give.fields.carriage')" :decimals="2" :help="__('farmer_credits.give.carriage_help')" />
                <x-form.select name="payment_account_id" :label="__('farmer_credits.give.fields.payment_account_id')" :options="$accounts" :value="$cash" />
                <x-form.text name="note" :label="__('farmer_credits.give.fields.note')" maxlength="300" />
                @if ($mayOver && ($errors->has('override_reason') || old('override_reason')))<x-form.text name="override_reason" :label="__('farmer_credits.give.fields.override_reason')" maxlength="200" />@elseif ($errors->has('override_reason'))<p class="error">{{ $errors->first('override_reason') }}</p>@endif
                @foreach (['items', 'payments', 'charges', 'party_id'] as $field)@if ($errors->has($field))<p class="error sm:col-span-2">{{ $errors->first($field) }}</p>@endif @endforeach
            </section>
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
        </form>
        <script type="application/json" data-rates>{!! \Illuminate\Support\Js::encode(array_map(fn ($c) => $c['rate'], $choices)) !!}</script>
        <script>
            (() => {
                const form = document.querySelector('[data-give]'), out = form?.querySelector('[data-total]');
                if (!out) return;
                const rates = JSON.parse(document.querySelector('[data-rates]').textContent), lines = [...form.querySelectorAll('[data-line]')];
                const n = (i) => parseFloat((i?.value || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
                const show = () => {
                    let sum = 0;
                    lines.forEach((l, i) => { const [q, r] = l.querySelectorAll('input'); sum += n(q) * n(r); if (i > 0) l.classList.toggle('hidden', !l.querySelector('select').value && !lines[i - 1].querySelector('select').value); });
                    out.classList.toggle('hidden', sum <= 0);
                    out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
                };
                lines.forEach((l) => l.querySelector('select').addEventListener('change', (e) => { l.querySelectorAll('input')[1].value = rates[e.target.value] || ''; }));
                form.addEventListener('input', show); form.addEventListener('change', show); show();
            })();
        </script>
    @endif
</x-layouts.panel>
