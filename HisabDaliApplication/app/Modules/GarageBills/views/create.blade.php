{{-- M84.03 The bill of a job that is ready. Needs $job, $draft (JobMoney::draft), $money, $here (item id => thousandths in the store), $ask (the customer has to agree first), $agreed, $stores, $accounts, $cash, $key. Added by hand (batch 47). --}}
@php
    use App\Modules\GarageJobs\Models\GarageJobConsent; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display;
    $taka = fn (?int $paisa) => $paisa === null ? null : ($paisa === 0 ? '0' : rtrim(rtrim(Money::toTaka($paisa), '0'), '.')); $now = max(0, $draft['total'] - $money['free']); $parts = collect($draft['rows'])->contains(fn ($r) => $r['line']->item?->track_stock); $askNow = $ask || $errors->has('yes_how');
@endphp
<x-layouts.panel :title="__('garage_bills.one', ['n' => $job->number()])">
    @include('garage_bills::partials.head', ['heading' => __('garage_bills.one', ['n' => $job->number()])])
    <form method="POST" action="{{ route('panel.garage_bills.store', $job) }}" class="max-w-2xl space-y-4" novalidate data-bill>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error">{{ $message }}</p>@enderror @error('items')<p class="error">{{ $message }}</p>@enderror
        <section class="card">
            <p class="text-sm text-gray-600">{{ __($draft['rows'] === [] ? 'garage_bills.form.no_lines' : 'garage_bills.form.help') }}</p>
            @foreach (collect($draft['rows'])->groupBy(fn ($r) => $r['line']->kind) as $kind => $rows)
                <h2 class="mt-3 font-semibold">{{ __('garage_bills.kinds.'.$kind) }}</h2>
                @foreach ($rows as $row)
                    @php $line = $row['line']; $id = (string) $line->getKey(); $isFree = old('form_key') !== null ? (bool) old('free.'.$id) : $row['free']; $lies = $line->item?->track_stock ? ($here[(string) $line->item_id] ?? 0) : null; @endphp
                    <div class="border-b border-gray-100 py-3 last:border-0" data-line data-qty="{{ (float) $line->qty }}">
                        <p class="font-medium">{{ $line->name }}@if ($line->qtyText() !== '') × {{ $line->qtyText() }}@endif</p>
                        @if ($lies !== null)<p @class(['text-sm', 'text-rose-700' => $lies < Num::parse((string) $line->qty, Num::QTY), 'text-gray-600' => $lies >= Num::parse((string) $line->qty, Num::QTY)])>{{ __('garage_bills.form.stock', ['n' => ($lies < 0 ? '-' : '').Display::quantity(Num::format(abs($lies), 3)).' '.$line->unit]) }}</p>@endif
                        @if ($line->kind === 'labour' && ! $line->isDone())<p class="text-sm text-amber-900">{{ __('garage_bills.form.not_done') }}</p>@endif
                        @if ($line->kind === 'labour')@includeIf('garage_mechanics::partials.hands_of', ['line' => $line])@endif
                        <div class="mt-1 grid grid-cols-2 gap-3"><x-form.number :name="'rates['.$id.']'" :label="__('garage_bills.fields.rate')" :value="$row['free'] ? $taka($line->price_paisa) : $taka($row['rate'])" data-rate /><x-form.number :name="'discounts['.$id.']'" :label="__('garage_bills.fields.line_discount')" data-less /></div>
                        <label class="mt-1 flex items-center gap-2 py-1 text-sm"><input type="checkbox" name="free[{{ $id }}]" value="1" class="size-5" data-free @checked($isFree)> {{ __('garage_bills.fields.free') }}</label>
                    </div>
                @endforeach
            @endforeach
            @if ($draft['rows'] !== [])<details class="mt-2" @if (filled(old('discount_value')) || $errors->has('discount_value')) open @endif><summary class="cursor-pointer py-1 text-sm text-emerald-800">{{ __('garage_bills.form.less') }}</summary><div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="discount_value" :label="__('garage_bills.fields.discount_value')" /><x-form.select name="discount_type" :label="__('garage_bills.fields.discount_type')" :options="__('garage_bills.discount_types')" value="amount" /></div></details>@endif
            @if ($parts && count($stores) > 1)<div class="mt-3"><x-form.select name="store" :label="__('garage_bills.fields.store')" :options="$stores" :value="array_key_first($stores)" /></div>@endif
        </section>

        <section class="card">
            <h2 class="font-semibold">{{ __('garage_bills.form.money') }}</h2>
            <p class="mt-1 flex justify-between gap-3 text-lg"><span>{{ __('garage_bills.form.total') }}</span><span class="font-semibold" data-total>{{ Money::show($draft['total']) }}</span></p>
            @if ($draft['vat'] > 0)<p class="text-sm text-gray-600">{{ __('garage_bills.form.vat', ['sum' => Money::show($draft['vat'])]) }}</p>@endif
            @if ($money['free'] > 0)<p class="flex justify-between gap-3"><span>{{ __('garage_bills.form.free_now') }}</span><span>{{ Money::show($money['free']) }}</span></p>@endif
            @if ($askNow)<div class="mt-3 rounded-lg bg-amber-50 p-3"><p class="text-sm text-amber-900">@if ($agreed){{ __('garage_bills.form.agreed', ['sum' => Money::show($agreed->agreed_paisa)]) }} @endif{{ __('garage_bills.form.ask') }}</p>
                <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.select name="yes_how" :label="__('garage_bills.fields.yes_how')" :options="['' => '-'] + collect(GarageJobConsent::HOW)->mapWithKeys(fn ($h) => [$h => __('garage_bills.how.'.$h)])->all()" /><x-form.text name="yes_by" :label="__('garage_bills.fields.yes_by')" maxlength="60" /></div></div>@endif
            <div class="mt-3 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('garage_bills.fields.paid')" :value="$now > 0 ? $taka($now) : null" :help="__('garage_bills.form.paid_help')" /><x-form.select name="account_id" :label="__('garage_bills.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            @if ($money['free'] > 0)<fieldset class="mt-3"><legend class="label">{{ __('garage_bills.form.rest') }}</legend>@foreach (['later', 'back', ...(Access::allows('service.garage.bill.manage') ? ['keep'] : [])] as $one)<label class="flex items-center gap-2 py-1"><input type="radio" name="rest" value="{{ $one }}" @checked(old('rest', 'later') === $one)> {{ __('garage_bills.form.rests.'.$one) }}</label>@endforeach</fieldset>@endif
            @error('override_reason')<div class="mt-2"><x-form.text name="override_reason" :label="__('garage_bills.fields.override_reason')" maxlength="200" /></div>@enderror
        </section>

        @includeIf('garage_warranties::partials.bill', ['job' => $job])
        @includeIf('garage_reminders::partials.bill', ['job' => $job])

        <section class="card">
            <h2 class="font-semibold">{{ __('garage_bills.form.give_back') }}</h2>
            <label class="mt-1 flex items-center gap-2 py-2"><input type="checkbox" name="deliver" value="1" class="size-5" @checked(old('form_key') === null || old('deliver'))> {{ __('garage_bills.fields.deliver') }}</label>
            <x-form.text name="taken_by" :label="__('garage_bills.fields.taken_by')" maxlength="60" />
        </section>
        <div class="flex flex-wrap items-center gap-3"><button type="submit" class="btn-primary w-full !py-3 text-base sm:w-auto">{{ __('garage_bills.form.save') }}</button><a href="{{ route('panel.garage_bills.draft', $job) }}" class="btn-secondary">{{ __('garage_bills.form.draft') }}</a></div>
        @if ($parts)<p class="help">{{ __('garage_bills.form.last') }}</p>@endif
    </form>
    @if ($draft['vat'] === 0)
    <script>
        (() => {
            // Only a help: the bill is reckoned again when it is saved.
            const box = document.querySelector('[data-bill]'), bangla = '০১২৩৪৫৬৭৮৯', en = @js(app()->getLocale() === 'en'), paid = box.querySelector('[name=paid]'), before = {{ (int) $money['free'] }} / 100, off = box.querySelector('[name=discount_value]');
            const num = (t) => parseFloat(String(t ?? '').replace(/[০-৯]/g, (c) => bangla.indexOf(c)).replace(/,/g, '')) || 0, say = (t) => en ? String(t) : String(t).replace(/\d/g, (c) => bangla[c]);
            let typed = false;
            paid.addEventListener('input', () => { typed = true; });
            box.addEventListener('input', (e) => {
                if (e.target === paid) return;
                let sum = 0;
                box.querySelectorAll('[data-line]').forEach((el) => { if (!el.querySelector('[data-free]').checked) sum += num(el.querySelector('[data-rate]').value) * parseFloat(el.dataset.qty) - num(el.querySelector('[data-less]').value); });
                if (off) sum -= box.querySelector('[name=discount_type]').value === 'percent' ? sum * num(off.value) / 100 : num(off.value);
                sum = Math.max(0, Math.round(sum * 100) / 100);
                box.querySelector('[data-total]').textContent = '৳' + say(sum.toLocaleString('en-IN'));
                if (!typed) paid.value = sum > before ? say(Math.round((sum - before) * 100) / 100) : '';
            });
        })();
    </script>
    @endif
</x-layouts.panel>
