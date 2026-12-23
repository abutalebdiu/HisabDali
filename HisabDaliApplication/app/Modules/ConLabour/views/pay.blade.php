{{-- M45.03 Pay one or many at once (/panel/con_labour/pay). Needs what WagePayController::create gives. Added by hand (batch 28). --}}
@php use App\Modules\ConLabour\Support\ConLabourSettings; use App\Modules\Ledger\Support\Money; $again = old('form_key') !== null; @endphp
<x-layouts.panel :title="__('con_labour.pay.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_labour.pay.title') }}</h1>
    @include('con_labour::partials.nav', ['at' => 'pay'])
    <form method="GET" action="{{ route('panel.con_labour.pay') }}" class="mb-3 grid max-w-3xl grid-cols-2 items-end gap-2 sm:flex sm:flex-wrap">
        <div class="col-span-2"><label for="p_project" class="label">{{ __('con_labour.pay.filter') }}</label><select id="p_project" name="project" class="input"><option value="">{{ __('con_labour.every_site') }}</option>@foreach ($projects as $id => $name)<option value="{{ $id }}" @selected((string) $project?->getKey() === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        <div><label for="p_until" class="label">{{ __('con_labour.fields.until') }}</label><input type="date" id="p_until" name="until" value="{{ $until }}" max="{{ $today }}" class="input"></div>
        <button type="submit" class="btn-secondary justify-center">{{ __('con_labour.buttons.show') }}</button>
    </form>
    @if ($people->isEmpty())
        <p class="card max-w-3xl text-gray-600">{{ __('con_labour.pay.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.con_labour.pay.store') }}" class="max-w-3xl space-y-3" novalidate id="pay">
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="project_id" value="{{ $project?->getKey() }}">
            <p class="text-sm text-gray-600">{{ __('con_labour.pay.help') }}</p>
            @error('pay')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($people as $w) @php $id = (string) $w->party_id; $on = $again ? (bool) old("pay.$id.on") : ($sums[$id] ?? 0) > 0; @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3" data-pay>
                        <label class="flex min-w-0 flex-1 items-center gap-3"><input type="checkbox" name="pay[{{ $id }}][on]" value="1" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" aria-label="{{ __('con_labour.pay.pick', ['name' => $w->name()]) }}" @checked($on)>
                            <span class="min-w-0"><span class="block font-medium">{{ $w->name() }}</span><span class="text-xs text-gray-600">{{ ConLabourSettings::tradeLabel($w->skill) }} · {{ __('con_labour.owed') }} {{ Money::show($owed[$id]) }}</span></span></label>
                        <div class="w-32"><x-form.number :name="'pay['.$id.'][amount]'" :value="($sums[$id] ?? 0) - ($off[$id] ?? 0) > 0 ? Money::toTaka($sums[$id] - ($off[$id] ?? 0)) : null" :aria-label="__('con_labour.fields.amount').': '.$w->name()" /></div>
                        @if (isset($advance[$id]))<div class="flex w-full items-center gap-3 pl-9"><label for="off_{{ $id }}" class="min-w-0 flex-1 text-sm text-amber-800">{{ __('con_labour.pay.off', ['sum' => Money::show($advance[$id])]) }}</label><div class="w-32"><x-form.number :name="'pay['.$id.'][off]'" id="off_{{ $id }}" :value="($off[$id] ?? 0) > 0 ? Money::toTaka($off[$id]) : null" /></div></div>@endif
                        @error("pay.$id")<p class="error w-full" role="alert">{{ $message }}</p>@enderror
                    </li>
                @endforeach
            </ul>
            <div class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="account_id" :label="__('con_labour.fields.account_id')" :options="$accounts" :value="$account" required />
                <x-form.date name="day" :label="__('con_labour.fields.day')" :value="$today" required />
                <div class="sm:col-span-2"><x-form.text name="note" :label="__('con_labour.fields.note')" maxlength="120" /></div>
            </div>
            <div class="card sticky bottom-2 flex items-center justify-between gap-3 shadow-lg"><p class="text-sm" data-total hidden><span class="text-gray-600">{{ __('con_labour.pay.total') }}</span><br><strong class="tabular-nums" data-money></strong></p><button type="submit" class="btn-primary ml-auto">{{ __('con_labour.buttons.pay_now') }}</button></div>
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
    <p class="mt-4 max-w-3xl text-sm text-gray-600">{{ __('con_labour.pay.advance') }} <a href="{{ route('panel.con_labour.workers') }}" class="btn-link">{{ __('con_labour.nav.workers') }}</a></p>
</x-layouts.panel>
