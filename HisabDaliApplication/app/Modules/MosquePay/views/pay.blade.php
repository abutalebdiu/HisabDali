{{-- M48.03 Pay one or all at once (/panel/mosque_pay/pay). Needs what PayMoneyController::create gives. Added by hand (batch 30). --}}
@php use App\Modules\MosquePay\Support\PayHouses; use App\Modules\Ledger\Support\Money; $again = old('form_key') !== null; @endphp
<x-layouts.panel :title="PayHouses::say('pay.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ PayHouses::say('pay.title') }}</h1>
    @include('mosque_pay::partials.nav', ['at' => 'pay'])
    @if ($people->isEmpty())
        <p class="card max-w-3xl text-gray-600">{{ PayHouses::say('pay.none') }}@if ($own) <a href="{{ PayHouses::route('sheet') }}" class="underline">{{ PayHouses::say('nav.sheet') }}</a>@endif</p>
    @else
        <form method="POST" action="{{ PayHouses::route('pay.store', array_filter(['person' => $one])) }}" class="max-w-3xl space-y-3" novalidate id="pay">
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            <p class="text-sm text-gray-600">{{ PayHouses::say('pay.help') }}@if ($one) <a href="{{ PayHouses::route('pay') }}" class="btn-link !px-0">{{ PayHouses::say('pay.everybody') }}</a>@endif</p>
            @error('pay')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($people as $s) @php $id = (string) $s->getKey(); $on = $again ? (bool) old("pay.$id.on") : true; @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3" data-pay>
                        <label class="flex min-w-0 flex-1 items-center gap-3"><input type="checkbox" name="pay[{{ $id }}][on]" value="1" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" aria-label="{{ PayHouses::say('pay.pick', ['name' => $s->name()]) }}" @checked($on)>
                            <span class="min-w-0"><span class="block font-medium">{{ $s->name() }}</span><span class="text-xs text-gray-600">{{ $s->postLabel() }} · {{ PayHouses::say('owed') }} {{ Money::show($owed[$id]) }}</span></span></label>
                        <div class="w-32"><x-form.number :name="'pay['.$id.'][amount]'" :value="Money::toTaka($owed[$id])" :aria-label="PayHouses::say('fields.amount').': '.$s->name()" /></div>
                        @error("pay.$id")<p class="error w-full" role="alert">{{ $message }}</p>@enderror
                    </li>
                @endforeach
            </ul>
            <div class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="account_id" :label="PayHouses::say('fields.account_id')" :options="$accounts" :value="$account" required />
                <x-form.date name="day" :label="PayHouses::say('fields.paid_on')" :value="$today" required />
                @if (PayHouses::funds(\App\Support\Access\CurrentBusiness::get()))<div class="sm:col-span-2">@include('funds::partials.pick')
                    @if ($zakat && ($errors->has('zakat_yes') || old('zakat_yes')))
                        <div class="mt-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="alert"><p>{{ PayHouses::say('errors.zakat_yes') }}</p><p class="mt-1 text-xs">{{ PayHouses::say('pay.zakat_source') }}</p>
                            <label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="zakat_yes" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(old('zakat_yes'))>{{ PayHouses::say('pay.zakat_yes') }}</label></div>
                    @endif</div>@endif
                <x-form.text name="reference" :label="PayHouses::say('fields.reference')" maxlength="60" />
                <x-form.text name="note" :label="PayHouses::say('fields.note')" maxlength="120" />
            </div>
            <div class="card sticky bottom-2 flex items-center justify-between gap-3 shadow-lg"><p class="text-sm" data-total hidden><span class="text-gray-600">{{ PayHouses::say('total') }}</span><br><strong class="tabular-nums" data-money></strong></p><button type="submit" class="btn-primary ml-auto py-3">{{ PayHouses::say('buttons.pay_now') }}</button></div>
        </form>
        <script>
            (() => {
                const form = document.getElementById('pay'), bn = '০১২৩৪৫৬৭৮৯', isBn = document.documentElement.lang === 'bn';
                const num = (v) => parseFloat(String(v).replace(/[০-৯]/g, (d) => bn.indexOf(d)).replace(/[,\s]/g, '')) || 0;
                const add = () => {
                    let sum = 0;
                    form.querySelectorAll('[data-pay]').forEach((row) => { if (row.querySelector('input[type=checkbox]').checked) sum += num(row.querySelector('input[type=text]').value); });
                    const s = sum.toLocaleString('en-IN', { maximumFractionDigits: 2 });
                    form.querySelector('[data-money]').textContent = '৳' + (isBn ? s.replace(/[0-9]/g, (d) => bn[d]) : s); form.querySelector('[data-total]').hidden = false;
                };
                form.addEventListener('input', add); form.addEventListener('change', add); add();
            })();
        </script>
    @endif
    <p class="mt-4 max-w-3xl text-sm text-gray-600">{{ PayHouses::say('pay.advance') }} @if ($loans)<a href="{{ $loans }}" class="btn-link !px-0">{{ PayHouses::say('buttons.loan') }}</a>@endif</p>
</x-layouts.panel>
