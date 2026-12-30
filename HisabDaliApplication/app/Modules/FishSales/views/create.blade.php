{{--
    M85.04 A harvest of one day: out of which pond how much, and where it went.
    Works without javascript; the small script only shows the sum and hides the
    name of another fish. Needs $kind, $party, $choices, $pond, $wait,
    $parties, $mayParty, $payments, $payment, $rows, $today, $formKey.
    Added by hand (batch 47).
--}}
@php
    use App\Modules\FishSales\Models\FishSale; use App\Modules\FishSales\Support\FishSaleSettings; use App\Support\Display; use Carbon\CarbonImmutable;
    $arot = $kind === FishSale::AROT; $wholesale = $kind === FishSale::WHOLESALE; $sold = $wholesale || $kind === FishSale::RETAIL; $priced = $sold || $kind === FishSale::HOME;
    $old = old('rows'); $filled = is_array($old) && array_filter(array_keys($old), fn ($i) => (int) $i >= $rows[0]) !== [];
    $waits = $wait !== [] || $errors->has('wait_ok') || $errors->has('wait_reason') || old('wait_ok'); $costs = is_array(old('costs')) ? old('costs') : [];
@endphp
<x-layouts.panel :title="__('fish_sales.new.'.$kind)">
    <a href="{{ route('panel.fish_sales.index') }}" class="btn-link !px-0">← {{ __('fish_sales.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('fish_sales.new.'.$kind) }}</h1>
    <nav class="my-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('fish_sales.fields.kind') }}">@foreach (FishSale::KINDS as $k)<a href="{{ route('panel.fish_sales.create', array_filter(['kind' => $k, 'of' => $pond])) }}" @if ($k === $kind) aria-current="true" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $kind, 'border-gray-200 bg-white text-gray-600' => $k !== $kind])>{{ __('fish_sales.kinds.'.$k) }}</a>@endforeach</nav>
    @if ($choices === [])<p class="card max-w-3xl text-gray-600">{{ __('fish_sales.no_cycles') }}@if (Route::has('panel.fish_cycles.index')) <a href="{{ route('panel.fish_cycles.index') }}" class="underline">{{ __('fish_sales.to_cycles') }}</a>@endif</p>
    @else
    @if ($wait !== [])<div class="card mb-4 max-w-3xl border-red-300 text-sm text-red-800" role="alert">{{ __('fish_sales.wait', ['who' => implode('; ', array_map(fn ($w) => __('fish_sales.wait_one', ['name' => $w['name'], 'day' => Display::date(CarbonImmutable::parse($w['until']))]), $wait))]) }}</div>@endif
    <form method="POST" action="{{ route('panel.fish_sales.store') }}" class="max-w-3xl space-y-4" novalidate data-sale data-maund="{{ (int) FishSaleSettings::get('maund_kg') }}">
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="kind" value="{{ $kind }}">
        @foreach (['form_key', 'form', 'batch', 'heads', 'kind_id', 'unit'] as $bag)@error($bag)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card space-y-3" aria-label="{{ __('fish_sales.parts.what') }}">
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.date name="done_on" :label="__('fish_sales.fields.done_on')" :value="$today" :max="$today" required />
                @if ($arot || $wholesale)
                    <x-form.select name="party_id" :label="__($arot ? 'fish_sales.fields.arot' : 'fish_sales.fields.party_id')" :options="$parties" :value="$party" :help="$arot ? null : __('fish_sales.help.party')" />
                    @if ($mayParty)<x-form.text name="party_name" :label="__($arot ? 'fish_sales.fields.arot_name' : 'fish_sales.fields.party_name')" maxlength="100" />@endif
                @endif
            </div>
            @error('rows')<p class="error" role="alert">{{ $message }}</p>@enderror
            @include('fish_sales::_rows', ['from' => 0, 'until' => $rows[0]])
            <details @if ($filled) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">+ {{ __('fish_sales.more_rows') }}</summary><div class="mt-3 space-y-3">@include('fish_sales::_rows', ['from' => $rows[0], 'until' => $rows[1]])</div></details>
            <p class="help">{{ __('fish_sales.help.pieces') }}</p>
            @if ($errors->has('more_ok') || old('more_ok'))<div class="rounded-lg border border-amber-300 p-3 text-sm"><p class="error" role="alert">{{ $errors->first('more_ok') }}</p><label class="mt-2 flex items-start gap-2"><input type="checkbox" name="more_ok" value="1" class="mt-0.5 h-5 w-5" @checked(old('more_ok'))> {{ __('fish_sales.fields.more_ok') }}</label></div>@endif
            @if ($priced)
                <x-form.number name="total" :label="__('fish_sales.fields.total')" :help="__($sold ? 'fish_sales.help.total' : 'fish_sales.help.home')" />
                <p class="hidden font-semibold" data-total data-word="{{ __('fish_sales.sum') }}" aria-live="polite"></p>
            @endif
            @if ($kind === FishSale::GIVEN)<p class="help">{{ __('fish_sales.help.given') }}</p>@endif
        </section>

        @if ($waits)
            <fieldset class="card space-y-3 border-red-300"><legend class="float-left mb-1 w-full font-semibold">{{ __('fish_sales.parts.wait') }}</legend>
                <label class="clear-both flex items-start gap-2 text-sm"><input type="checkbox" name="wait_ok" value="1" class="mt-0.5 h-5 w-5" @checked(old('wait_ok'))> {{ __('fish_sales.fields.wait_ok') }}</label>@error('wait_ok')<p class="error" role="alert">{{ $message }}</p>@enderror
                <x-form.text name="wait_reason" :label="__('fish_sales.fields.wait_reason')" maxlength="200" /></fieldset>
        @endif

        @if ($sold)
            <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ __('fish_sales.parts.pay') }}</legend>
                @if ($wholesale)<div class="clear-both flex flex-wrap gap-2 text-sm">@foreach (['now', 'part', 'due'] as $pay)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="pay" value="{{ $pay }}" class="h-5 w-5" @checked(old('pay', 'now') === $pay)> {{ __('fish_sales.pays.'.$pay) }}</label>@endforeach</div>@error('pay')<p class="error">{{ $message }}</p>@enderror
                @else<p class="clear-both text-sm text-gray-600">{{ __('fish_sales.help.retail') }}</p>@endif
                <div class="grid gap-3 sm:grid-cols-2">
                    @if ($wholesale)<x-form.number name="paid" :label="__('fish_sales.fields.paid')" />@endif
                    <x-form.select name="payment_account_id" :label="__('fish_sales.fields.payment_account_id')" :options="$payments" :value="$payment" />
                </div>
            </fieldset>
        @elseif ($arot)
            <section class="card grid gap-3 sm:grid-cols-2" aria-label="{{ __('fish_sales.parts.way') }}"><x-form.number name="crates" :label="__('fish_sales.fields.crates')" :decimals="0" /><x-form.text name="carried_by" :label="__('fish_sales.fields.carried_by')" maxlength="120" /></section>
        @endif
        <details class="card" @if (array_filter($costs) !== [] || $errors->has('costs.*') || $errors->has('cost_account_id')) open @endif><summary class="cursor-pointer font-semibold">{{ __('fish_sales.parts.costs') }}</summary>
            <p class="help">{{ __('fish_sales.help.costs') }}</p>@include('fish_sales::_costs')</details>
        <section class="card"><x-form.text name="note" :label="__('fish_sales.fields.note')" maxlength="300" /></section>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn-primary w-full justify-center text-lg sm:w-auto">{{ __($arot ? 'fish_sales.save_sent' : 'fish_sales.save') }}</button>
            @if ($arot)<button type="submit" name="then" value="slip" class="btn-secondary w-full justify-center sm:w-auto">{{ __('fish_sales.save_slip') }}</button>@endif
        </div>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-sale]');
            if (!form) return;
            const out = form.querySelector('[data-total]'), n = (el) => el ? parseFloat(el.value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0 : 0, maund = parseInt(form.dataset.maund, 10);
            const show = () => {
                let sum = 0;
                form.querySelectorAll('[data-row]').forEach((row) => {
                    const f = (k) => row.querySelector('[name$="[' + k + ']"]'), by = f('rate_by')?.value, kg = n(f('maund')) * maund + n(f('kg'));
                    row.querySelector('[data-other]').hidden = !f('of').value.endsWith('|other');
                    sum += by === 'all' ? n(f('rate')) : n(f('rate')) * kg / (by === 'maund' ? maund : 1);
                });
                if (!out) return;
                sum = sum || n(form.elements.total);
                out.classList.toggle('hidden', !(sum > 0));
                out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
            };
            form.addEventListener('input', show); form.addEventListener('change', show); show();
        })();
    </script>
    @endif
</x-layouts.panel>
