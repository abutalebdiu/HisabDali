{{-- M47.04 Pay one or many of the team at once (/panel/free_team/pay). Needs what TeamPayController::create gives. Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; $again = old('form_key') !== null; @endphp
<x-layouts.panel :title="__('free_team.pay.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('free_team.pay.title') }}</h1>
    @include('free_team::partials.nav', ['at' => 'pay'])
    @if ($people->isEmpty())
        <p class="card max-w-3xl text-gray-600">{{ __('free_team.pay.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.free_team.pay.store') }}" class="max-w-3xl space-y-3" novalidate id="pay">
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            <p class="text-sm text-gray-600">{{ __('free_team.pay.help') }}@if ($one) <a href="{{ route('panel.free_team.pay') }}" class="btn-link !px-0">{{ __('free_team.pay.everybody') }}</a>@endif</p>
            @error('pay')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($people as $p) @php $id = (string) $p->getKey(); $on = $again ? (bool) old("pay.$id.on") : true; @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3" data-pay>
                        <label class="flex min-w-0 flex-1 items-center gap-3"><input type="checkbox" name="pay[{{ $id }}][on]" value="1" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" aria-label="{{ __('free_team.pay.pick', ['name' => $p->name()]) }}" @checked($on)>
                            <span class="min-w-0"><span class="block font-medium">{{ $p->name() }}</span><span class="text-xs text-gray-600">{{ $p->kindLabel() }} · {{ __('free_team.owed') }} {{ Money::show($owed[$id]) }}</span></span></label>
                        <div class="w-32"><x-form.number :name="'pay['.$id.'][amount]'" :value="Money::toTaka($owed[$id])" :aria-label="__('free_team.fields.amount').': '.$p->name()" /></div>
                        @isset($employees[(string) $p->party_id])<p class="w-full text-xs text-amber-800">{{ __('free_team.employee') }}</p>@endisset
                        @error("pay.$id")<p class="error w-full" role="alert">{{ $message }}</p>@enderror
                    </li>
                @endforeach
            </ul>
            <div class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="account_id" :label="__('free_team.fields.account_id')" :options="$accounts" :value="$account" required />
                <x-form.date name="day" :label="__('free_team.fields.paid_on')" :value="$today" required />
                <x-form.text name="reference" :label="__('free_team.fields.reference')" maxlength="60" />
                <x-form.text name="note" :label="__('free_team.fields.note')" maxlength="120" />
            </div>
            <div class="card sticky bottom-2 flex items-center justify-between gap-3 shadow-lg"><p class="text-sm" data-total hidden><span class="text-gray-600">{{ __('free_team.pay.total') }}</span><br><strong class="tabular-nums" data-money></strong></p><button type="submit" class="btn-primary ml-auto">{{ __('free_team.buttons.pay_now') }}</button></div>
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
    <p class="mt-4 max-w-3xl text-sm text-gray-600">{{ __('free_team.pay.advance') }} @if ($loans)<a href="{{ $loans }}" class="btn-link">{{ __('free_team.buttons.loan') }}</a>@endif</p>
</x-layouts.panel>
