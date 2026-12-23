{{-- M45.05 Money of a client (/panel/con_bills/money/create?project=…&kind=…). Needs what ConMoneyController::create() gives. Added by hand (batch 28). --}}
@php
    use App\Modules\ConBills\Support\ClientMoney; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $id = (string) $project->getKey(); $top = ['bill' => $money['due'], 'retention' => $money['retention'], 'security' => $money['security'], 'advance' => null][$kind];
    $sum = $kind === 'bill' ? array_sum($dues) : $top; $empty = $sum !== null && $sum <= 0; $cuts = $errors->hasAny(['vat', 'tax', 'retention', 'other', 'other_words', 'vat_no', 'tax_no', 'vat_on', 'tax_on']) || collect(['vat', 'tax', 'retention', 'other'])->contains(fn ($k) => filled(old($k)));
@endphp
<x-layouts.panel :title="__('con_bills.money.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_bills.project', $project) }}" class="btn-link !px-0">← {{ $project->name }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_bills.money.title') }}</h1>
    <p class="mb-3 text-gray-700">{{ $project->name }} · {{ __('con_bills.money.from', ['client' => $project->party->name]) }}</p>
    <p class="label">{{ __('con_bills.money.what_for') }}</p>
    <nav class="mb-3 flex flex-wrap gap-2 text-sm">@foreach (array_keys(ClientMoney::PARTS) as $one)<a href="{{ route('panel.con_bills.money.create', ['project' => $id, 'kind' => $one]) }}" @if ($one === $kind) aria-current="page" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $one === $kind, 'border-gray-200 bg-white text-gray-700' => $one !== $kind])>{{ __('con_bills.kinds.'.$one) }}</a>@endforeach</nav>
    @if ($kind !== 'security')@include('con_bills::partials.undecided')@endif
    @if ($empty)<p class="card text-gray-600">{{ __('con_bills.money.nothing') }}</p>
    @else
    <form method="POST" action="{{ route('panel.con_bills.money.store') }}" class="max-w-3xl space-y-4" novalidate id="con-money" @if ($sum !== null) data-due="{{ $sum }}" @endif>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="project_id" value="{{ $id }}"><input type="hidden" name="kind" value="{{ $kind }}">
        @foreach (['form', 'form_key', 'kind'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card space-y-3">
            <p class="text-sm text-gray-700">{{ match ($kind) { 'bill' => __('con_bills.money.due_now', ['amount' => Money::show($sum)]), 'advance' => __('con_bills.money.advance_help'), default => __('con_bills.money.held_now', ['amount' => Money::show($sum)]) } }}</p>
            @if ($kind === 'bill' && $bills->count() > 1)
                <div><label for="bill_id" class="label">{{ __('con_bills.fields.bill_id') }}</label><select id="bill_id" name="bill_id" class="input"><option value="">{{ __('con_bills.money.oldest') }}</option>@foreach ($bills as $one)<option value="{{ $one->getKey() }}" @selected((string) old('bill_id', $bill) === (string) $one->getKey())>{{ $one->label() }}, {{ __('con_bills.due_of', ['amount' => Money::show($dues[(string) $one->getKey()])]) }}</option>@endforeach</select></div>
            @endif
            @if ($kind === 'security')
                <p class="help">{{ __('con_bills.money.security_help') }}</p>
                <x-form.select name="security_id" :label="__('con_bills.fields.security_id')" :options="$securities->mapWithKeys(fn ($s) => [(string) $s->getKey() => $s->kindLabel().', '.Money::show($held[(string) $s->getKey()])])->all()" :value="$security ?? ($securities->count() === 1 ? $securities->first()->getKey() : null)" required />
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.number name="cash" :label="__('con_bills.fields.cash')" class="text-lg" />
                <x-form.select name="account_id" :label="__('con_bills.fields.account_id')" :options="$accounts" :value="$cash" />
                <x-form.date name="day" :label="__('con_bills.fields.day')" :value="$today" :max="$today" required />
                <x-form.text name="note" :label="__('con_bills.fields.note')" maxlength="150" />
            </div>
        </section>
        @if ($parts !== [])
        <details class="card" @if ($cuts || ($kind === 'bill' && $project->is_government)) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_bills.money.cut') }}</summary>
            <p class="help">{{ __('con_bills.money.cut_help') }}</p>
            @foreach (['vat', 'tax'] as $of)
                <fieldset class="mt-3 border-t border-gray-100 pt-3"><legend class="sr-only">{{ __('con_bills.fields.'.$of) }}</legend><div class="grid gap-3 sm:grid-cols-3">
                    <x-form.number :name="$of" :label="__('con_bills.fields.'.$of)" /><x-form.text :name="$of.'_no'" :label="__('con_bills.fields.'.$of.'_no')" maxlength="80" /><x-form.date :name="$of.'_on'" :label="__('con_bills.fields.'.$of.'_on')" /></div>
                    <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $of }}_got" value="1" class="size-4" @checked(old($of.'_got'))>{{ __('con_bills.fields.got') }}</label></fieldset>
            @endforeach
            @if (in_array('retention', $parts, true))
                <div class="mt-3 grid gap-3 border-t border-gray-100 pt-3 sm:grid-cols-3"><x-form.number name="retention" :label="__('con_bills.money.retention_more')" /><x-form.number name="other" :label="__('con_bills.fields.other')" /><x-form.text name="other_words" :label="__('con_bills.fields.other_words')" maxlength="150" /></div>
            @endif
        </details>
        <p class="text-sm" id="con-money-sum" hidden>{{ __('con_bills.money.sum') }}: <strong class="tabular-nums"></strong> <span class="block text-xs text-gray-600">{{ __('con_bills.money.sum_help') }}</span></p>
        @endif
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('con_bills.money.save') }}</button>
    </form>
    <script>
        (() => { const f = document.getElementById('con-money'), p = document.getElementById('con-money-sum'); if (! f || ! p) return; const bn = document.documentElement.lang !== 'en', out = p.querySelector('strong'), boxes = ['cash', 'vat', 'tax', 'retention', 'other'].map(n => f.elements[n]).filter(Boolean);
            const read = v => parseFloat(v.replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[^0-9.]/g, '')) || 0;
            const draw = () => { const n = boxes.reduce((s, b) => s + read(b.value), 0); p.hidden = n === 0; out.textContent = '৳' + n.toLocaleString(bn ? 'bn-BD' : 'en-IN', { maximumFractionDigits: 2 }); out.classList.toggle('text-red-700', f.dataset.due !== undefined && Math.round(n * 100) > Number(f.dataset.due)); };
            boxes.forEach(b => b.addEventListener('input', draw)); draw(); })();
    </script>
    @endif
</x-layouts.panel>
