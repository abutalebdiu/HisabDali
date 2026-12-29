{{-- M77.02 A new bill: tests by search and tap, less, money, all in one press (/panel/diag_bills/create). Works without javascript: the server adds up. No field for a name (but the partial of DiagPatients), an illness or a result. Needs what DiagBillController::create gives. Added by hand (batch 45). --}}
@php
    use App\Modules\DiagBills\Models\DiagBill; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $old = fn (string $k, ?string $else = null) => is_string(old($k)) ? old($k) : $else;
    $picked = array_filter((array) old('tests', []), 'is_string'); $pay = $old('pay', 'whole'); $lessOpen = $errors->hasAny(['less', 'less_percent', 'less_why']) || filled($old('less')) || filled($old('less_percent'));
@endphp
<x-layouts.panel :title="__('diag_bills.new.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('diag_bills.new.title') }}</h1>
    @include('diag_bills::partials.nav')
    @if ($groups->isEmpty())<p class="card max-w-2xl text-gray-700">{{ __('diag_bills.tests_first') }} @allowed('health.diagnostic.test.manage')<a href="{{ route('panel.diag_tests.create') }}" class="underline">{{ __('diag_bills.buttons.tests') }}</a>@endallowed</p>@else
    <form method="POST" action="{{ route('panel.diag_bills.store') }}" class="max-w-2xl space-y-4" novalidate data-diag-bill>@csrf
        <input type="hidden" name="form_key" value="{{ $old('form_key', $key) }}">
        <section class="card"><h2 class="mb-2 font-semibold">{{ __('diag_bills.new.tests') }}</h2>
            <input type="search" class="input mb-2" placeholder="{{ __('diag_tests.search') }}" aria-label="{{ __('diag_tests.search') }}" autocomplete="off" data-find hidden>
            @error('tests')<p class="error mb-2">{{ $message }}</p>@enderror
            <div class="max-h-[26rem] overflow-y-auto">
                @foreach ($groups as $kind => $tests)<fieldset data-group class="mb-2"><legend class="sticky top-0 w-full bg-white py-1 text-sm font-semibold text-gray-700">{{ __('diag_tests.options.kind.'.$kind) }}</legend>
                    @foreach ($tests as $test) @php $id = (string) $test->getKey(); $paisa = $prices[$id]->amount_paisa; @endphp
                        <label class="mb-1 flex min-h-12 items-center gap-3 rounded-lg border border-gray-200 px-3 py-2 hover:bg-gray-50 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50" data-test="{{ mb_strtolower($test->name.' '.$test->short_name) }}"><input type="checkbox" name="tests[]" value="{{ $id }}" class="h-6 w-6 shrink-0 rounded text-emerald-600" data-price="{{ $paisa }}" @checked(in_array($id, $picked, true))><span class="min-w-0 flex-1 break-words">{{ $test->name }}</span><span class="shrink-0 font-semibold tabular-nums">{{ $paisa === 0 ? __('diag_tests.prices.free') : Money::show($paisa) }}</span></label>
                    @endforeach</fieldset>@endforeach
            </div>
        </section>

        @if (view()->exists('diag_patients::partials.choose') || view()->exists('diag_referrers::partials.choose'))<div class="space-y-3">@includeIf('diag_patients::partials.choose')@includeIf('diag_referrers::partials.choose')</div>@endif

        <section class="card">
            @if ($less > 0)
                <details @if ($lessOpen) open @endif><summary class="cursor-pointer font-medium text-emerald-800">{{ __('diag_bills.new.less') }}</summary>
                    <div class="mt-3 grid grid-cols-2 gap-3"><x-form.number name="less" :label="__('diag_bills.fields.less')" /><x-form.number name="less_percent" :label="__('diag_bills.fields.less_percent')" />
                        <div class="col-span-2"><x-form.select name="less_why" :label="__('diag_bills.fields.less_why')" :options="__('diag_bills.less_why')" /></div></div>
                    <p class="help">{{ __('diag_bills.new.less_help') }}@unless ($manage) {{ __('diag_bills.new.less_some', ['n' => Display::number($less)]) }}@endunless</p></details>
            @else<p class="text-xs text-gray-600">{{ __('diag_bills.new.less_none') }}</p>@endif
        </section>

        <section class="card space-y-3">
            <fieldset><legend class="label">{{ __('diag_bills.fields.pay') }}</legend><div class="grid gap-2 sm:grid-cols-3">@foreach (__('diag_bills.new.pay') as $k => $words)<label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="pay" value="{{ $k }}" class="h-5 w-5 text-emerald-600" @checked($pay === $k)> {{ $words }}</label>@endforeach</div></fieldset>
            <div data-part><x-form.number name="paid" :label="__('diag_bills.fields.paid_part')" class="text-lg" /></div>
            <div data-where><x-form.select name="account_id" :label="__('diag_bills.fields.account_id')" :options="$accounts" :value="$account" /></div>
        </section>

        <details class="card" @if ($errors->hasAny(['ready_day', 'ready_time', 'day']) || filled($old('ready_day')) || ($old('day') !== null && $old('day') !== $today)) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-800">{{ __('diag_bills.new.more') }}</summary>
            <div class="mt-3 grid grid-cols-2 gap-3"><x-form.date name="ready_day" :label="__('diag_bills.fields.ready_day')" :min="$today" /><div><label for="ready_time" class="label">{{ __('diag_bills.fields.ready_time') }}</label><input type="time" id="ready_time" name="ready_time" value="{{ $old('ready_time') }}" class="input">@error('ready_time')<p class="error">{{ $message }}</p>@enderror</div></div>
            <p class="help mb-3">{{ __('diag_bills.new.ready_help') }}</p>
            <x-form.date name="day" :label="__('diag_bills.fields.day')" :value="$today" :max="$today" /></details>

        <div class="sticky bottom-0 -mx-1 rounded-t-lg border border-gray-200 bg-white p-3 shadow-lg"><p class="mb-2 flex items-baseline justify-between text-xl font-bold" data-total hidden aria-live="polite"><span>{{ __('diag_bills.new.to_pay') }} <span class="text-sm font-normal text-gray-600" data-count data-word="{{ __('diag_bills.new.count') }}"></span></span><span class="tabular-nums" data-sum></span></p>
            <button type="submit" class="btn-primary w-full justify-center py-3 text-lg">{{ __('diag_bills.buttons.write') }}</button></div>
        <p class="text-xs text-gray-600">{{ __('diag_bills.new.no_words') }}</p>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-diag-bill]'), find = form.querySelector('[data-find]'), total = form.querySelector('[data-total]'), en = document.documentElement.lang === 'en';
            const latin = (s) => (s || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)), n = (name) => parseFloat(latin(form.querySelector(`[name=${name}]`)?.value).replace(/[,\s]/g, '')) || 0;
            const local = (x) => x.toLocaleString(en ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2}), shows = (box, on) => { if (box) box.hidden = ! on; };
            const show = () => {
                const on = [...form.querySelectorAll('[data-price]:checked')], gross = on.reduce((s, x) => s + Number(x.dataset.price), 0) / 100, pay = form.querySelector('[name=pay]:checked')?.value;
                const less = n('less') || Math.floor(gross * n('less_percent') + 0.000001) / 100;
                total.hidden = on.length === 0;
                total.querySelector('[data-sum]').textContent = '৳' + local(Math.max(0, gross - less));
                const count = total.querySelector('[data-count]'); count.textContent = count.dataset.word.replace(':n', local(on.length));
                shows(form.querySelector('[data-part]'), pay === 'part'); shows(form.querySelector('[data-where]'), pay !== 'later');
            };
            find.hidden = false;
            find.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
            find.addEventListener('input', () => { const w = find.value.trim().toLowerCase();
                form.querySelectorAll('[data-group]').forEach((g) => { let any = false; g.querySelectorAll('[data-test]').forEach((t) => { const hit = t.dataset.test.includes(w); t.hidden = ! hit; any ||= hit; }); g.hidden = ! any; }); });
            form.addEventListener('input', show); show();
        })();
    </script>
    @endif
</x-layouts.panel>
