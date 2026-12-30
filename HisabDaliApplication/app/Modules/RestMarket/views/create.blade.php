{{-- M82.04 One form for the whole market of the morning (/panel/rest_market/create?from=last|list&rows=). Needs $things, $units, $last, $rows, $loose, $buy, $n, $suppliers, $accounts, $account, $today, $key, $hasLast, $hasList. Works without javascript; the script adds the sum, the last price and more rows. Added by hand (batch 46). --}}
@php use App\Modules\RestMarket\Requests\MarketRequest; use App\Modules\RestMarket\Support\MarketSettings; use App\Modules\RestMarket\Support\Things; $val = fn ($v) => is_scalar($v) ? (string) $v : ''; $paid = $val(old('paid', 'all')); $hints = $things->mapWithKeys(fn ($i) => [App\Modules\Items\Models\Item::normalizeName($i->name) => isset($last[(string) $i->id]) ? __('rest_market.form.last', ['price' => Things::price($last[(string) $i->id]['paisa'], $i)]) : __('rest_market.form.kept_in', ['unit' => $i->unitSymbol()])]); @endphp
<x-layouts.panel :title="__('rest_market.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rest_market.index') }}" class="btn-link !px-0">← {{ __('rest_market.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rest_market.new') }}</h1>
    @if ($hasLast || $hasList)<div class="mb-3 flex flex-wrap gap-2">@if ($hasLast)<a href="{{ route('panel.rest_market.create', ['from' => 'last']) }}" class="btn-secondary">{{ __('rest_market.form.from_last') }}</a>@endif @if ($hasList)<a href="{{ route('panel.rest_market.create', ['from' => 'list']) }}" class="btn-secondary">{{ __('rest_market.form.from_list') }}</a>@endif</div>@endif
    <form method="POST" action="{{ route('panel.rest_market.store') }}" class="card max-w-2xl space-y-4" data-rest-market novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @foreach ($buy as $id)<input type="hidden" name="buy[]" value="{{ $id }}">@endforeach
        @foreach (['form', 'goods', 'loose', 'buy'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <fieldset class="space-y-3"><legend class="label">{{ __('rest_market.form.goods') }}</legend>
            <p class="help !mt-0">{{ __('rest_market.form.goods_help') }}</p>
            <datalist id="rest_things">@foreach ($things as $i)<option value="{{ $i->name }}">{{ $hints[App\Modules\Items\Models\Item::normalizeName($i->name)] ?? '' }}</option>@endforeach</datalist>
            @for ($i = 0; $i < $n; $i++) @php $r = is_array($rows[$i] ?? null) ? $rows[$i] : []; $k = App\Modules\Items\Models\Item::normalizeName($val($r['name'] ?? null)); @endphp
                <div class="space-y-1 border-b border-gray-100 pb-3" data-row>
                    <div class="grid grid-cols-6 gap-2 sm:grid-cols-12">
                        <input type="text" name="goods[{{ $i }}][name]" value="{{ $val($r['name'] ?? null) }}" list="rest_things" maxlength="100" autocomplete="off" class="input col-span-6 sm:col-span-5" placeholder="{{ __('rest_market.fields.name') }}" aria-label="{{ __('rest_market.fields.name') }}" data-name>
                        <input type="text" name="goods[{{ $i }}][qty]" value="{{ $val($r['qty'] ?? null) }}" maxlength="40" autocomplete="off" class="input col-span-2" placeholder="{{ filled($r['was'] ?? null) ? $val($r['was']) : __('rest_market.fields.qty') }}" aria-label="{{ __('rest_market.fields.qty') }}">
                        <select name="goods[{{ $i }}][unit_id]" class="input col-span-2 !px-1 sm:col-span-2" aria-label="{{ __('rest_market.fields.unit_id') }}"><option value="">{{ __('rest_market.form.own_unit') }}</option>@foreach ($units as $id => $name)<option value="{{ $id }}" @selected($val($r['unit_id'] ?? null) === (string) $id)>{{ $name }}</option>@endforeach</select>
                        <input type="text" name="goods[{{ $i }}][sum]" value="{{ $val($r['sum'] ?? null) }}" inputmode="decimal" autocomplete="off" class="input col-span-2 text-lg sm:col-span-3" placeholder="{{ __('rest_market.fields.sum') }}" aria-label="{{ __('rest_market.fields.sum') }}" data-sum>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-4 text-sm text-gray-600"><label class="inline-flex min-h-8 items-center gap-2"><input type="checkbox" name="goods[{{ $i }}][new]" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(! empty($r['new']))> {{ __('rest_market.fields.new') }}</label><span data-hint>{{ $hints[$k] ?? '' }}</span></div>
                    @foreach (['name', 'qty', 'unit_id', 'sum'] as $f)@error("goods.$i.$f")<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
                </div>
            @endfor
            @if ($n < (int) MarketSettings::get('rows_max'))<a href="{{ route('panel.rest_market.create', array_filter(['from' => $buy !== [] ? 'list' : request()->query('from'), 'rows' => $n + 10], is_scalar(...))) }}" class="btn-link !px-0" data-more>{{ __('rest_market.form.more') }}</a>@endif
        </fieldset>
        <fieldset class="space-y-2"><legend class="label">{{ __('rest_market.form.loose') }}</legend>
            <p class="help !mt-0">{{ __('rest_market.form.loose_help') }}</p>
            @for ($i = 0, $m = max((int) MarketSettings::get('loose_rows'), min((int) MarketSettings::get('loose_max'), count($loose))); $i < $m; $i++) @php $r = is_array($loose[$i] ?? null) ? $loose[$i] : []; @endphp
                <div class="grid grid-cols-[1fr_7rem] gap-2"><input type="text" name="loose[{{ $i }}][words]" value="{{ $val($r['words'] ?? null) }}" maxlength="100" class="input" placeholder="{{ __('rest_market.loose.example') }}" aria-label="{{ __('rest_market.fields.words') }}"><input type="text" name="loose[{{ $i }}][sum]" value="{{ $val($r['sum'] ?? null) }}" inputmode="decimal" autocomplete="off" class="input text-lg" placeholder="{{ __('rest_market.fields.sum') }}" aria-label="{{ __('rest_market.fields.sum') }}" data-sum></div>
                @foreach (['words', 'sum'] as $f)@error("loose.$i.$f")<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @endfor
        </fieldset>
        <p class="rounded-lg bg-gray-50 p-3 text-lg font-semibold" data-total hidden></p>
        <fieldset><legend class="label">{{ __('rest_market.fields.paid') }}</legend>
            <div class="grid gap-2 sm:grid-cols-3">@foreach (MarketRequest::PAID as $one)<label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="paid" value="{{ $one }}" class="h-5 w-5 text-emerald-600" @checked($paid === $one)> {{ __('rest_market.paid.'.$one) }}</label>@endforeach</div>
            @error('paid')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <div data-paid="part"><x-form.number name="paid_now" :label="__('rest_market.fields.paid_now')" /></div>
        <div data-paid="all part"><x-form.select name="account_id" :label="__('rest_market.fields.account_id')" :options="$accounts" :value="$account" /></div>
        <fieldset class="grid gap-3 sm:grid-cols-2"><legend class="label">{{ __('rest_market.form.who') }}</legend>
            @if ($suppliers !== [])<x-form.select name="party_id" :options="$suppliers" :aria-label="__('rest_market.fields.party_id')" />@endif<x-form.text name="who" maxlength="100" :placeholder="__('rest_market.fields.who')" :aria-label="__('rest_market.fields.who')" />
            <p class="help !mt-0 sm:col-span-2">{{ __('rest_market.form.who_help') }}</p></fieldset>
        <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('rest_market.fields.day')" :value="$today" required /><x-form.text name="bought_by" :label="__('rest_market.fields.bought_by')" maxlength="60" /></div>
        <x-form.text name="note" :label="__('rest_market.fields.note')" maxlength="200" />
        <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('rest_market.form.save') }}</button>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-rest-market]'); if (!form) return;
            const hints = {{ Illuminate\Support\Js::from($hints) }}, word = {{ Illuminate\Support\Js::from(__('rest_market.form.total', ['sum' => 'SUM'])) }}, bn = {{ Illuminate\Support\Js::from(app()->getLocale() === 'bn') }};
            const num = v => parseFloat(String(v).replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
            const show = n => '৳' + n.toLocaleString('en-IN', {maximumFractionDigits: 2}).replace(/\d/g, d => bn ? '০১২৩৪৫৬৭৮৯'[d] : d);
            const add = () => { let s = 0; form.querySelectorAll('[data-sum]').forEach(i => s += num(i.value)); const t = form.querySelector('[data-total]'); t.hidden = !s; t.textContent = word.replace('SUM', show(s)); };
            const pay = () => { const p = form.querySelector('[name=paid]:checked')?.value; form.querySelectorAll('[data-paid]').forEach(d => d.hidden = !d.dataset.paid.split(' ').includes(p)); };
            form.addEventListener('input', e => { if (e.target.matches('[data-sum]')) add(); if (e.target.matches('[data-name]')) e.target.closest('[data-row]').querySelector('[data-hint]').textContent = hints[e.target.value.trim().replace(/\s+/g, ' ').toLowerCase()] || ''; });
            form.addEventListener('change', e => { if (e.target.name === 'paid') pay(); });
            form.querySelector('[data-more]')?.addEventListener('click', e => { e.preventDefault(); const rows = form.querySelectorAll('[data-row]'), n = rows.length; if (n >= {{ (int) MarketSettings::get('rows_max') }}) return; const c = rows[n - 1].cloneNode(true);
                c.querySelectorAll('[name]').forEach(f => { f.name = f.name.replace(/goods\[\d+\]/, 'goods[' + n + ']'); if (f.type === 'checkbox') f.checked = false; else f.value = ''; }); c.querySelectorAll('.error').forEach(x => x.remove()); c.querySelector('[data-hint]').textContent = ''; rows[n - 1].after(c); c.querySelector('[data-name]').focus(); });
            add(); pay();
        })();
    </script>
</x-layouts.panel>
