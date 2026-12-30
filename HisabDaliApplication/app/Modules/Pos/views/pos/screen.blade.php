{{--
    M14.01 POS counter (with M14.03 retail / wholesale price). Written by
    hand (batch 9; not a CRUD page).

    Search by name or code, or scan a barcode (the scanner types the item's
    code and presses Enter): the item is added, or its quantity goes up by
    one. Quantity with - / +, unit, rate (from the price lists through the
    rate route; a rate typed by hand is never overwritten), discount per
    line and on the bill (within the role's limit), walk-in or a customer,
    money on one or more accounts, change shown. The figures come from the
    server (quote route, VAT included when it is on); the bill is saved by
    PosSale (origin pos) and the receipt opens.

    Keys: F2 search, F4 customer, F8 money, F9 or Ctrl+Enter save, Esc
    clears the search.

    Added by hand (batch 10): the outlet's shift (M14.05), and selling while
    the internet is down (M14.06). The page sends every bill with its own id
    and waits for the answer; with none it keeps the bill in this browser
    (core.blade.php), clears the counter for the next customer and sends the
    waiting bills by itself when the internet is back. Prices and VAT then
    come from the catalogue read last. The service worker (sw.blade.php)
    opens this page without internet. Without JavaScript the form still
    posts as before.

    Needs: $outlet, $outlets, $items, $parties, $accounts, $kind, $kinds,
    $limit, $maxLines, $maxPayments, $mayOverrideCredit, $shift, $shiftRequired, $offline (the
    settings the script needs), $openConflicts.
--}}
@php
    use App\Support\Display;
    $oldItems = array_values(array_filter((array) old('items', []), 'is_array'));
    $oldPayments = array_values(array_filter((array) old('payments', []), 'is_array'));
    $discountTypes = ['amount' => __('sales.discount_types.amount'), 'percent' => __('sales.discount_types.percent')];
    $kindNow = (string) old('kind', $kind);
    $autoPay = old('auto_pay', '1') ? '1' : '0';
@endphp
<x-layouts.panel :title="__('pos.title').' · '.$outlet->name">
    @include('feed_goods::partials.sale_note') {{-- batch 36 (M60.01) --}}
    @include('cloth_goods::partials.pick', ['to' => 'pos']) {{-- batch 37 (M62.01) --}}
    @include('serials::partials.pos') {{-- batch 38 (M63.01) --}}
    @include('med_goods::partials.pos') {{-- batch 46 (M83.03) --}}
    @include('small_goods::partials.keys') {{-- batch 39 (M66.02) --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-xl sm:text-2xl font-semibold">{{ __('pos.title') }}</h1>
            @if ($outlets->count() > 1)
                <label class="sr-only" for="pos_outlet">{{ __('pos.switch_outlet') }}</label>
                <select id="pos_outlet" class="input !w-auto" data-outlet-switch>
                    @foreach ($outlets as $o)
                        <option value="{{ route('panel.pos.screen', $o) }}" @selected($o->is($outlet))>{{ $o->name }}</option>
                    @endforeach
                </select>
            @else
                <span class="text-gray-600">· {{ $outlet->name }}</span>
            @endif
        </div>
        <div class="flex flex-wrap gap-2 text-sm">
            @allowed('commerce.pos.label.print')
            <a href="{{ route('panel.pos.labels', ['outlet_id' => $outlet->id]) }}" class="btn-link">{{ __('pos.labels_link') }}</a>
            @endallowed
            @allowed('commerce.pos.outlet.view')
            <a href="{{ route('panel.outlets.show', $outlet) }}" class="btn-link">{{ __('pos.outlet_link') }}</a>
            @endallowed
            @allowed('commerce.pos.sale.view')
            <a href="{{ route('panel.pos.offline', ['outlet' => $outlet->id]) }}" class="btn-link">{{ __('pos.offline.list_link') }}</a>
            @endallowed
        </div>
    </div>

    {{-- M14.05 shift, M14.06 internet and waiting bills (Added by hand, batch 10) --}}
    <div class="flex flex-wrap items-center gap-2 mb-3 text-sm">
        @if ($shift)
            <span @class(['rounded-full px-3 py-1', 'bg-emerald-100 text-emerald-800' => ! $shift->isOverdue(), 'bg-amber-100 text-amber-900' => $shift->isOverdue()])>
                {{ __($shift->isOverdue() ? 'pos_shifts.counter.overdue' : 'pos_shifts.counter.open', ['number' => $shift->number, 'since' => Display::digits($shift->opened_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}
            </span>
            @allowed('commerce.pos.shift.close')
            <a href="{{ route('panel.pos_shifts.close', $shift) }}" class="btn-link">{{ __('pos_shifts.counter.close') }}</a>
            @endallowed
        @else
            <span @class(['rounded-full px-3 py-1', 'bg-rose-100 text-rose-800' => $shiftRequired, 'bg-gray-100 text-gray-700' => ! $shiftRequired])>{{ __($shiftRequired ? 'pos_shifts.counter.needed' : 'pos_shifts.counter.none') }}</span>
            @allowed('commerce.pos.shift.open')
            <a href="{{ route('panel.pos_shifts.create', ['outlet' => $outlet->id]) }}" class="btn-link">{{ __('pos_shifts.counter.start') }}</a>
            @endallowed
        @endif
        @if ($openConflicts > 0)
            <a href="{{ route('panel.pos_stock_conflicts.index', ['status' => 'open']) }}" class="rounded-full bg-amber-100 text-amber-900 px-3 py-1 hover:underline">{{ __('pos_stock_conflicts.counter', ['count' => Display::number($openConflicts)]) }}</a>
        @endif
        <button type="button" class="rounded-full px-3 py-1 bg-emerald-100 text-emerald-800" data-net aria-live="polite" hidden></button>
    </div>

    <section class="card mb-3 space-y-2" data-queue hidden aria-labelledby="pos_queue_title">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="pos_queue_title" class="font-semibold">{{ __('pos.offline.queue_title') }}</h2>
            <button type="button" class="btn-secondary" data-queue-send>{{ __('pos.offline.send_now') }}</button>
        </div>
        <p class="text-sm text-gray-600">{{ __('pos.offline.queue_help') }}</p>
        <p class="text-sm text-amber-800" data-queue-note hidden></p>
        <ul class="divide-y text-sm" data-queue-list></ul>
    </section>

    <div class="mb-3 alert-success" role="status" data-kept hidden></div>
    <div class="mb-3 alert-error" role="alert" data-refused hidden></div>

    <form method="POST" action="{{ route('panel.pos.store', $outlet) }}" class="grid gap-4 lg:grid-cols-3" novalidate data-pos-form>
        @csrf
        <input type="hidden" name="auto_pay" value="{{ $autoPay }}" data-auto-pay>
        {{-- The bill's own id (M14.06), set by the script: a bill sent twice is saved once. --}}
        <input type="hidden" name="client_uuid" value="" data-client-uuid>

        @if ($errors->any())
            <div class="lg:col-span-3 alert-error" role="alert">
                @foreach (array_unique($errors->all()) as $message)
                    <p>{{ $message }}</p>
                @endforeach
            </div>
        @endif

        {{-- Items --}}
        <section class="lg:col-span-2 space-y-3">
            <div class="card space-y-2">
                <div class="flex flex-wrap items-center gap-3">
                    <fieldset class="flex gap-1" aria-label="{{ __('pos.kind') }}">
                        @foreach ($kinds as $k)
                            <label class="cursor-pointer">
                                <input type="radio" name="kind" value="{{ $k }}" class="peer sr-only" @checked($kindNow === $k) data-kind>
                                <span class="inline-block rounded-lg border px-3 py-1 text-sm peer-checked:bg-emerald-600 peer-checked:text-white peer-checked:border-emerald-600 peer-focus-visible:ring-2">{{ __('outlets.options.price_kind.'.$k) }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                    <span class="text-xs text-gray-500">{{ __('pos.kind_help') }}</span>
                </div>
                <div class="relative">
                    <label for="pos_search" class="label">{{ __('pos.search') }} <span class="text-xs text-gray-500">(F2)</span></label>
                    <input id="pos_search" type="search" class="input w-full text-lg" autocomplete="off" autofocus
                           placeholder="{{ __('pos.search_placeholder') }}" aria-controls="pos_results" aria-autocomplete="list" data-search>
                    <ul id="pos_results" role="listbox" class="absolute z-20 left-0 right-0 mt-1 max-h-80 overflow-auto rounded-lg border bg-white shadow-lg" hidden data-results></ul>
                    <p class="error mt-1" hidden data-search-error></p>
                </div>
            </div>

            <div class="space-y-2" data-lines aria-live="polite"></div>
            <p class="card text-center text-gray-500" data-empty>{{ __('pos.empty_cart') }}</p>
            <p class="text-xs text-gray-500">{{ __('pos.max_lines', ['max' => Display::number($maxLines)]) }} · {{ __('pos.keys') }}</p>
        </section>

        {{-- Customer, discount, money --}}
        <section class="space-y-3">
            <div class="card space-y-3">
                <div><x-form.select name="party_id" :label="__('pos.customer').' (F4)'" :value="old('party_id')" :options="$parties" :help="__('pos.walk_in_help')" data-party />
                    @include('parties::partials.find_by_mobile', ['for' => 'party_id']) {{-- batch 51 --}}</div>
                <div class="grid grid-cols-2 gap-2">
                    <x-form.select name="bill_discount_type" :label="__('pos.bill_discount')" :value="old('bill_discount_type', 'amount')" :options="$discountTypes" data-bill-dtype />
                    <x-form.number name="bill_discount_value" :label="__('pos.bill_discount_value')" :value="old('bill_discount_value')" :decimals="2" data-bill-dvalue />
                </div>
                <p class="help">
                    @if ($limit === null)
                        {{ __('sales.limit_none') }}
                    @else
                        {{ __('sales.limit_yours', ['limit' => Display::number(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'))]) }}
                    @endif
                </p>
            </div>

            <div class="card space-y-1 text-sm" aria-live="polite">
                <div class="flex justify-between"><span class="text-gray-600">{{ __('pos.subtotal') }}</span><span data-sum="subtotal">—</span></div>
                <div class="flex justify-between"><span class="text-gray-600">{{ __('pos.discount') }}</span><span data-sum="discount">—</span></div>
                <div class="flex justify-between" data-vat-row hidden><span class="text-gray-600">{{ __('pos.vat') }}</span><span data-sum="vat">—</span></div>
                <div class="flex justify-between text-xl font-bold text-emerald-700 border-t pt-1"><span>{{ __('pos.total') }}</span><span data-sum="total">—</span></div>
                <p class="error" hidden data-quote-error></p>
            </div>

            <div class="card space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-semibold">{{ __('pos.payments') }} <span class="text-xs text-gray-500">(F8)</span></h2>
                    <button type="button" class="btn-link" data-pay-all>{{ __('pos.pay_all') }}</button>
                </div>
                @include('parties::partials.credit_override')
                {{-- The bill is sent without reloading the page, so the reason box waits here (Added by hand, batch 10). --}}
                @if (! $errors->has('override_reason') && ! filled(old('override_reason')) && $mayOverrideCredit)
                    <div data-override hidden>
                        <x-form.text name="override_reason" :label="__('parties.credit.override_reason')" :value="null" maxlength="200" :help="__('parties.credit.override_help')" />
                    </div>
                @endif
                @for ($p = 0; $p < $maxPayments; $p++)
                    <div class="grid grid-cols-2 gap-2" @if ($p > 0 && empty($oldPayments[$p])) hidden data-more-payment @endif>
                        <x-form.select name="payments[{{ $p }}][account_id]" :label="$p === 0 ? __('pos.pay_account') : null" :value="$oldPayments[$p]['account_id'] ?? ($p === 0 ? $outlet->payment_account_id : '')" :options="$accounts" />
                        <x-form.number name="payments[{{ $p }}][amount]" :label="$p === 0 ? __('pos.pay_amount') : null" :value="$oldPayments[$p]['amount'] ?? null" :decimals="2" data-pay />
                    </div>
                @endfor
                @if ($maxPayments > 1)
                    <button type="button" class="btn-link !px-0" data-show-payment>+ {{ __('pos.add_payment') }}</button>
                @endif
                <div class="grid grid-cols-3 gap-2 text-sm border-t pt-2">
                    <div><p class="text-gray-500">{{ __('pos.paid') }}</p><p class="font-semibold" data-sum="paid">—</p></div>
                    <div><p class="text-gray-500">{{ __('pos.change') }}</p><p class="font-semibold text-emerald-700 text-lg" data-sum="change">—</p></div>
                    <div><p class="text-gray-500">{{ __('pos.due') }}</p><p class="font-semibold text-amber-700" data-sum="due">—</p></div>
                </div>
                <p class="text-sm text-amber-800" hidden data-walkin-warning>{{ __('pos.walk_in_must_pay') }}</p>
            </div>

            <details class="card" @if (old('notes')) open @endif>
                <summary class="cursor-pointer text-sm font-medium">{{ __('pos.notes') }}</summary>
                <div class="mt-2"><x-form.textarea name="notes" :label="null" :value="old('notes')" maxlength="500" rows="2" /></div>
            </details>

            <button type="submit" class="btn-primary w-full justify-center text-lg py-3" data-save>{{ __('pos.save') }} (F9)</button>
        </section>
    </form>

    @include('pos::pos.partials.core')
    <script>
        (() => {
            const P = window.HisabPos;
            const items = @js($items);
            const oldLines = @js($oldItems);
            const maxLines = {{ (int) $maxLines }};
            const bn = @js(app()->getLocale() === 'bn');
            const rateUrl = @js(route('panel.pos.rate', $outlet));
            const quoteUrl = @js(route('panel.pos.quote', $outlet));
            const dtypes = @js($discountTypes);
            const t = @js([
                'unit' => __('pos.unit'), 'qty' => __('pos.qty'), 'rate' => __('pos.rate'), 'discount' => __('pos.line_discount'),
                'remove' => __('pos.remove'), 'less' => __('pos.less'), 'more' => __('pos.more'), 'stock' => __('pos.in_stock'),
                'fromList' => __('pos.from_list'), 'notFound' => __('pos.not_found'), 'tooMany' => __('pos.errors.too_many_lines', ['max' => Display::number($maxLines)]),
                'noLines' => __('pos.errors.no_lines'), 'code' => __('pos.code'),
                ...__('pos.offline.js'),
            ]);
            // M14.06 (Added by hand, batch 10)
            const offline = @js($offline);
            const partyNames = @js((object) $parties);
            const accountNames = @js((object) $accounts);
            const limit = @js($limit);
            let cat = { items, prices: null, vat_inclusive: offline.vat_inclusive };
            const form = document.querySelector('[data-pos-form]');
            const box = form.querySelector('[data-lines]');
            const search = form.querySelector('[data-search]');
            const results = form.querySelector('[data-results]');
            const searchError = form.querySelector('[data-search-error]');
            const autoPayInput = form.querySelector('[data-auto-pay]');
            const pays = () => [...form.querySelectorAll('[data-pay]')];

            const { digits, num, paisa } = P;
            const local = (s) => bn ? String(s).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : String(s);
            const show = (p) => {
                const [w, f] = (Math.abs(p) / 100).toFixed(2).split('.');
                const g = w.length > 3 ? w.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + w.slice(-3) : w;
                return (p < 0 ? '-' : '') + '৳' + local(g + '.' + f);
            };
            const qtyText = (q) => local(String(Math.round(q * 1000) / 1000));
            const el = (tag, attrs = {}, text = null) => {
                const e = document.createElement(tag);
                Object.entries(attrs).forEach(([k, v]) => k === 'class' ? e.className = v : e.setAttribute(k, v));
                if (text !== null) e.textContent = text;
                return e;
            };

            // Batch 46 (M83.03): the price of a unit, its own where it has one (a strip or box of medicine), in taka.
            const priceOf = (info, unitId) => ((info.prices?.[unitId] ?? info.sell * (info.units[unitId]?.factor ?? 1000000) / 1000000) / 100).toFixed(2);

            // ---- Lines ----------------------------------------------------
            const ownRate = (rate) => rate.value === '' || (rate.dataset.auto !== undefined && rate.value === rate.dataset.auto);

            const fetchRate = (line) => {
                const rate = line.querySelector('[data-rate]');
                if (!ownRate(rate)) return;
                const itemId = line.dataset.item;
                const unitId = line.querySelector('[data-unit]').value;
                const q = new URLSearchParams({ item_id: itemId, unit_id: unitId, party_id: form.querySelector('[data-party]').value || '', kind: form.querySelector('[data-kind]:checked')?.value || '' });
                fetch(rateUrl + '?' + q, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then((r) => r.ok ? r.json() : null)
                    .catch(() => {
                        // No internet: the price lists read last (M14.06).
                        const own = P.rate(cat, itemId, unitId, form.querySelector('[data-party]').value || null, form.querySelector('[data-kind]:checked')?.value || '');
                        return own ? { rate: P.taka(own.rate), list_name: own.name } : null;
                    })
                    .then((d) => {
                        if (!d || d.rate === null || !ownRate(rate) || line.querySelector('[data-unit]').value !== unitId) return;
                        rate.value = d.rate; rate.dataset.auto = d.rate;
                        line.querySelector('[data-list-rate]').value = d.rate;
                        const hint = line.querySelector('[data-hint]');
                        hint.textContent = d.list_name ? t.fromList.replace(':name', d.list_name) : '';
                        recalc();
                    })
                    .catch(() => {});
            };

            const renumber = () => {
                [...box.querySelectorAll('[data-line]')].forEach((line, i) => {
                    line.querySelectorAll('[data-name]').forEach((f) => f.name = `items[${i}][${f.dataset.name}]`);
                });
                form.querySelector('[data-empty]').hidden = box.querySelector('[data-line]') !== null;
            };

            const addLine = (row, fromSearch) => {
                const info = items[row.item_id];
                if (!info) return null;
                const unitId = row.unit_id && info.units[row.unit_id] ? row.unit_id : info.unit;

                if (fromSearch) {
                    const same = [...box.querySelectorAll('[data-line]')].find((l) => l.dataset.item === row.item_id && l.querySelector('[data-unit]').value === unitId);
                    if (same) {
                        const q = same.querySelector('[data-qty]');
                        q.value = qtyText(num(q.value) + 1);
                        same.classList.add('ring-2', 'ring-emerald-400');
                        setTimeout(() => same.classList.remove('ring-2', 'ring-emerald-400'), 400);
                        recalc();
                        return same;
                    }
                }

                if (box.querySelectorAll('[data-line]').length >= maxLines) {
                    searchError.textContent = t.tooMany; searchError.hidden = false;
                    return null;
                }

                const line = el('div', { class: 'card !p-3 grid grid-cols-12 gap-2 items-end', 'data-line': '' });
                line.dataset.item = row.item_id;

                const head = el('div', { class: 'col-span-12 flex items-start justify-between gap-2' });
                const title = el('div');
                title.appendChild(el('p', { class: 'font-medium' }, info.name));
                const sub = [];
                if (info.code) sub.push(t.code + ': ' + info.code);
                if (info.stocked && info.on_hand !== null) sub.push(t.stock.replace(':qty', window.HisabMeds?.stock(info) ?? (qtyText(num(info.on_hand)) + ' ' + (info.units[info.unit]?.label ?? ''))));
                title.appendChild(el('p', { class: 'text-xs text-gray-500' }, sub.join(' · ')));
                title.appendChild(el('p', { class: 'text-xs text-emerald-700', 'data-hint': '' }, ''));
                const remove = el('button', { type: 'button', class: 'btn-link text-red-600 !px-1', 'aria-label': t.remove + ': ' + info.name, 'data-remove': '' }, '✕');
                head.append(title, remove);
                line.appendChild(head);

                const hidden = el('input', { type: 'hidden', 'data-name': 'item_id', value: row.item_id });
                line.appendChild(hidden);
                line.appendChild(el('input', { type: 'hidden', 'data-name': 'list_rate', 'data-list-rate': '', value: row.list_rate ?? '' }));

                const unitBox = el('label', { class: 'col-span-4 sm:col-span-2 text-xs text-gray-600' }, t.unit);
                const unit = el('select', { class: 'input mt-1', 'data-name': 'unit_id', 'data-unit': '' });
                Object.entries(info.units).forEach(([id, u]) => { const o = el('option', { value: id }, u.label); o.selected = id === unitId; unit.appendChild(o); });
                unitBox.appendChild(unit);

                const qtyBox = el('div', { class: 'col-span-8 sm:col-span-3' });
                qtyBox.appendChild(el('span', { class: 'text-xs text-gray-600' }, t.qty));
                const qtyRow = el('div', { class: 'flex mt-1' });
                const minus = el('button', { type: 'button', class: 'btn-secondary !px-3', 'aria-label': t.less, 'data-step': '-1' }, '−');
                const qty = el('input', { type: 'text', inputmode: 'decimal', class: 'input text-center mx-1 min-w-0', 'data-name': 'qty', 'data-qty': '', 'aria-label': t.qty });
                qty.value = row.qty !== undefined && row.qty !== null && row.qty !== '' ? row.qty : qtyText(1);
                const plus = el('button', { type: 'button', class: 'btn-secondary !px-3', 'aria-label': t.more, 'data-step': '1' }, '+');
                qtyRow.append(minus, qty, plus);
                qtyBox.appendChild(qtyRow);

                const rateBox = el('label', { class: 'col-span-4 sm:col-span-2 text-xs text-gray-600' }, t.rate);
                const rate = el('input', { type: 'text', inputmode: 'decimal', class: 'input mt-1 text-right', 'data-name': 'rate', 'data-rate': '' });
                if (row.rate !== undefined && row.rate !== null && row.rate !== '') {
                    rate.value = row.rate;
                } else if (info.sell !== null) {
                    // The item's own price at once; the price lists' answer replaces it.
                    rate.value = priceOf(info, unitId);
                    rate.dataset.auto = rate.value;
                    line.querySelector('[data-list-rate]').value = rate.value;
                }
                rateBox.appendChild(rate);

                const discBox = el('div', { class: 'col-span-5 sm:col-span-3' });
                discBox.appendChild(el('span', { class: 'text-xs text-gray-600' }, t.discount));
                const discRow = el('div', { class: 'flex gap-1 mt-1' });
                const dtype = el('select', { class: 'input !w-auto', 'data-name': 'discount_type', 'data-dtype': '', 'aria-label': t.discount });
                Object.entries(dtypes).forEach(([k, label]) => { const o = el('option', { value: k }, label); o.selected = k === (row.discount_type || 'amount'); dtype.appendChild(o); });
                const dvalue = el('input', { type: 'text', inputmode: 'decimal', class: 'input min-w-0 text-right', 'data-name': 'discount_value', 'data-dvalue': '', 'aria-label': t.discount });
                dvalue.value = row.discount_value ?? '';
                discRow.append(dtype, dvalue);
                discBox.appendChild(discRow);

                const amount = el('p', { class: 'col-span-3 sm:col-span-2 text-right font-semibold self-center', 'data-amount': '' }, '—');

                line.append(unitBox, qtyBox, rateBox, discBox, amount);
                window.HisabSerials?.add(line, info, row); // batch 38 (M63.01)
                window.HisabMeds?.add(line, info, (id) => showOthers(id)); // batch 46 (M83.03)
                box.appendChild(line);
                renumber();
                if (rate.dataset.auto !== undefined || rate.value === '') fetchRate(line);
                recalc();
                return line;
            };

            box.addEventListener('click', (e) => {
                const line = e.target.closest('[data-line]');
                if (!line) return;
                if (e.target.closest('[data-remove]')) { line.remove(); renumber(); recalc(); search.focus(); return; }
                const step = e.target.closest('[data-step]');
                if (step) {
                    const q = line.querySelector('[data-qty]');
                    q.value = qtyText(Math.max(0, num(q.value) + Number(step.dataset.step)));
                    recalc();
                }
            });
            box.addEventListener('change', (e) => {
                const line = e.target.closest('[data-line]');
                if (line && e.target.matches('[data-unit]')) {
                    const rate = line.querySelector('[data-rate]');
                    if (ownRate(rate)) {
                        const info = items[line.dataset.item];
                        if (info.sell !== null) { rate.value = priceOf(info, e.target.value); rate.dataset.auto = rate.value; }
                        line.querySelector('[data-hint]').textContent = '';
                    }
                    fetchRate(line);
                }
                recalc();
            });

            // ---- Search and scan -----------------------------------------
            let found = [], active = -1;
            const norm = (s) => digits(s).trim().toLowerCase();
            // Batch 39 (M66.01): an ISBN as books keep it; whether the person chose from the list with the arrows.
            const isbn = (q) => q.replace(/[\s-]/g, '') || '-';
            let moved = false;
            search.addEventListener('input', () => { moved = false; });
            search.addEventListener('keydown', (e) => { if (e.key.startsWith('Arrow')) moved = true; });
            const closeResults = () => { results.hidden = true; results.innerHTML = ''; found = []; active = -1; };
            const pick = (id) => { addLine({ item_id: id }, true); search.value = ''; closeResults(); search.focus(); };
            // Batch 37 (M62.01): a size and colour tapped in cloth_goods::partials.pick.
            document.addEventListener('cloth:pick', (e) => { if (items[e.detail]) pick(e.detail); });
            // Batch 39 (M66.02): a quick key; one without a name is a line of its own each time, its sum is typed.
            document.addEventListener('small:pick', (e) => { const line = addLine({ item_id: e.detail.item_id, unit_id: e.detail.unit_id }, !e.detail.loose); if (e.detail.loose) line?.querySelector('[data-rate]')?.focus(); });
            const drawResults = () => {
                results.innerHTML = '';
                found.forEach((id, i) => {
                    const info = items[id];
                    const li = el('li', { role: 'option', class: 'px-3 py-2 cursor-pointer flex justify-between gap-2 ' + (i === active ? 'bg-emerald-50' : 'hover:bg-gray-50'), 'aria-selected': i === active ? 'true' : 'false' });
                    li.appendChild(el('span', {}, info.name + (info.code ? ' · ' + info.code : '')));
                    if (info.sell !== null) li.appendChild(el('span', { class: 'text-gray-500 text-sm' }, show(info.generic === undefined ? info.sell : paisa(priceOf(info, info.unit)))));
                    li.addEventListener('mousedown', (ev) => { ev.preventDefault(); pick(id); });
                    results.appendChild(li);
                    window.HisabMeds?.row(li, id, info, (one) => showOthers(one)); // batch 46 (M83.03)
                });
                results.hidden = found.length === 0;
            };
            // Batch 46 (M83.03): other brands of the same generic, what is in the shop on top.
            const showOthers = (id) => { found = window.HisabMeds.others(items, id); active = -1; drawResults(); searchError.textContent = window.HisabMeds.empty; searchError.hidden = found.length > 0; search.focus(); };
            search.addEventListener('input', () => {
                searchError.hidden = true;
                const q = norm(search.value);
                if (q === '') { closeResults(); return; }
                found = Object.keys(items).filter((id) => {
                    const i = items[id];
                    return i.code.toLowerCase().startsWith(q) || (i.isbn ?? '').startsWith(isbn(q)) || i.name.toLowerCase().includes(q) || i.name_en.toLowerCase().includes(q) || (i.find ?? '').includes(q);
                });
                found = (window.HisabMeds?.sort(items, found, q) ?? found).slice(0, 8);
                active = found.length ? 0 : -1;
                drawResults();
            });
            search.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowDown' && found.length) { e.preventDefault(); active = (active + 1) % found.length; drawResults(); }
                else if (e.key === 'ArrowUp' && found.length) { e.preventDefault(); active = (active - 1 + found.length) % found.length; drawResults(); }
                else if (e.key === 'Escape') { search.value = ''; closeResults(); }
                else if (e.key === 'Enter') {
                    e.preventDefault();
                    const q = norm(search.value);
                    if (q === '') return;
                    // Batch 38 (M63.01): the IMEI or serial of a piece puts that piece on the bill.
                    const piece = window.HisabSerials?.find(items, q);
                    if (piece) { window.HisabSerials.scan(box, piece, () => addLine({ item_id: piece.id }, false)); search.value = ''; closeResults(); renumber(); recalc(); return; }
                    // A scanner types the exact code: that item first.
                    const exact = Object.keys(items).find((id) => items[id].code !== '' && items[id].code.toLowerCase() === q);
                    if (exact) { pick(exact); return; }
                    // Batch 39 (M66.01): the ISBN of a book; two editions with one number: choose from the list.
                    const books = Object.keys(items).filter((id) => items[id].isbn && items[id].isbn === isbn(q).toUpperCase());
                    if (books.length === 1) { pick(books[0]); return; }
                    if (books.length > 1 && !moved) { found = books; active = -1; drawResults(); return; }
                    if (active >= 0 && found[active]) { pick(found[active]); return; }
                    searchError.textContent = t.notFound.replace(':text', search.value); searchError.hidden = false;
                    search.select();
                }
            });
            search.addEventListener('blur', () => setTimeout(closeResults, 150));

            // ---- Sums, money and the server's quote ------------------------
            let serverTotal = null, quoteTimer = null, quoteSeq = 0;
            const rowsNow = () => [...box.querySelectorAll('[data-line]')].map((line) => ({
                qty: line.querySelector('[data-qty]').value, rate: line.querySelector('[data-rate]').value,
                discount_type: line.querySelector('[data-dtype]').value, discount_value: line.querySelector('[data-dvalue]').value,
                vat: cat.items[line.dataset.item]?.vat ?? items[line.dataset.item]?.vat ?? 0,
            }));
            // The same figures as the server's (core.blade.php), with VAT, so the counter is right without internet too.
            const localTotals = () => {
                const f = P.totals(rowsNow(), form.querySelector('[data-bill-dtype]').value, form.querySelector('[data-bill-dvalue]').value, cat.vat_inclusive);
                [...box.querySelectorAll('[data-line]')].forEach((line, i) => line.querySelector('[data-amount]').textContent = f.lines[i] > 0 ? show(f.lines[i]) : '—');
                return f;
            };
            const set = (k, v) => form.querySelector(`[data-sum="${k}"]`).textContent = v === null ? '—' : show(v);
            const money = (total) => {
                if (autoPayInput.value === '1') {
                    pays().forEach((p, i) => { if (i > 0) p.value = ''; });
                    pays()[0].value = total > 0 ? (total / 100).toFixed(2) : '';
                }
                let paid = 0;
                pays().forEach((p) => paid += paisa(p.value));
                set('paid', paid);
                set('change', Math.max(0, paid - total));
                set('due', Math.max(0, total - paid));
                form.querySelector('[data-walkin-warning]').hidden = !(total > paid && !form.querySelector('[data-party]').value);
            };
            const quote = () => {
                clearTimeout(quoteTimer);
                if (!box.querySelector('[data-line]')) return;
                quoteTimer = setTimeout(() => {
                    const seq = ++quoteSeq;
                    fetch(quoteUrl, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                        .then((r) => r.json().then((d) => [r.ok, d]))
                        .then(([ok, d]) => {
                            if (seq !== quoteSeq) return;
                            const err = form.querySelector('[data-quote-error]');
                            if (!ok) {
                                err.textContent = d.error || d.message || '';
                                err.hidden = err.textContent === '';
                                return;
                            }
                            err.hidden = true;
                            const p = paisa;
                            serverTotal = p(d.total);
                            set('subtotal', p(d.subtotal)); set('discount', p(d.discount)); set('vat', p(d.vat)); set('total', serverTotal);
                            form.querySelector('[data-vat-row]').hidden = p(d.vat) === 0;
                            money(serverTotal);
                        })
                        .catch(() => {});
                }, 350);
            };
            const recalc = () => {
                const s = localTotals();
                const any = box.querySelector('[data-line]') !== null;
                serverTotal = null;
                set('subtotal', any ? s.subtotal : null); set('discount', any ? s.discount : null); set('vat', any ? s.vat : null); set('total', any ? s.total : null);
                form.querySelector('[data-vat-row]').hidden = s.vat === 0;
                money(any ? s.total : 0);
                quote();
            };

            form.addEventListener('input', (e) => {
                if (e.target.matches('[data-pay]')) { autoPayInput.value = '0'; money(serverTotal ?? localTotals().total); return; }
                if (e.target.matches('[data-search]')) return;
                recalc();
            });
            form.querySelector('[data-bill-dtype]').addEventListener('change', recalc);
            form.querySelector('[data-party]').addEventListener('change', () => { box.querySelectorAll('[data-line]').forEach(fetchRate); recalc(); });
            form.querySelectorAll('[data-kind]').forEach((r) => r.addEventListener('change', () => { box.querySelectorAll('[data-line]').forEach(fetchRate); recalc(); }));
            form.querySelector('[data-pay-all]').addEventListener('click', () => { autoPayInput.value = '1'; money(serverTotal ?? localTotals().total); quote(); });
            form.querySelector('[data-show-payment]')?.addEventListener('click', (e) => {
                const next = form.querySelector('[data-more-payment][hidden]');
                if (next) next.hidden = false;
                if (!form.querySelector('[data-more-payment][hidden]')) e.target.hidden = true;
            });
            document.querySelector('[data-outlet-switch]')?.addEventListener('change', (e) => window.location = e.target.value);

            // ---- Internet, waiting bills (M14.06) --------------------------
            const queue = P.queue(offline.business, offline.outlet, offline.user);
            const uuidInput = form.querySelector('[data-client-uuid]');
            const netButton = document.querySelector('[data-net]');
            const queueCard = document.querySelector('[data-queue]');
            const queueList = queueCard.querySelector('[data-queue-list]');
            const queueNote = queueCard.querySelector('[data-queue-note]');
            const kept = document.querySelector('[data-kept]');
            const refused = document.querySelector('[data-refused]');
            // Answers that may turn out well later: the bill keeps waiting. Anything else needs a person.
            const LATER = ['SERVER_ERROR', 'MODULE_DISABLED', 'BUSINESS_SUSPENDED', 'BUSINESS_LIMITED', 'RATE_LIMITED', 'DEPENDENCY_REJECTED'];
            let online = navigator.onLine, sending = false, note = '', saving = false;
            uuidInput.value = P.uuid();

            const cookie = (name) => decodeURIComponent((document.cookie.split('; ').find((c) => c.startsWith(name + '=')) || '').slice(name.length + 1));
            // A request with a time limit; throws only when no answer came (no internet, too slow).
            const ask = (url, options = {}) => {
                const stop = new AbortController();
                const timer = setTimeout(() => stop.abort(), offline.timeout_seconds * 1000);
                return fetch(url, {
                    credentials: 'same-origin', signal: stop.signal, ...options,
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN'), ...(options.headers || {}) },
                }).finally(() => clearTimeout(timer)).then((r) => { if ([502, 503, 504].includes(r.status)) throw new Error('down'); return r; });
            };
            const when = (iso) => local(new Date(iso).toLocaleString('en-GB', { timeZone: 'Asia/Dhaka', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }));

            const draw = () => {
                const list = queue.list(), others = queue.others();
                const failed = list.filter((b) => b.state === 'failed').length;
                netButton.hidden = !offline.enabled || (online && list.length === 0 && others === 0);
                netButton.className = 'rounded-full px-3 py-1 ' + (failed ? 'bg-rose-100 text-rose-800' : online ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-900');
                netButton.textContent = (online ? t.online : t.offline) + (list.length ? ' · ' + t.waiting.replace(':count', local(list.length)) : '') + (failed ? ' · ' + t.failed.replace(':count', local(failed)) : '');
                queueCard.hidden = list.length === 0 && others === 0;
                queueNote.textContent = [note, others ? t.others.replace(':count', local(others)) : ''].filter(Boolean).join(' ');
                queueNote.hidden = queueNote.textContent === '';
                queueList.innerHTML = '';
                list.forEach((bill) => {
                    const li = el('li', { class: 'py-2 flex flex-wrap items-center justify-between gap-2' });
                    const text = el('div');
                    text.appendChild(el('p', { class: 'font-medium' }, `${bill.no} · ${when(bill.at)} · ${show(bill.total)}` + (bill.view.party ? ' · ' + bill.view.party : '')));
                    if (bill.error) text.appendChild(el('p', { class: bill.state === 'failed' ? 'text-rose-700' : 'text-amber-800' }, bill.error));
                    const buttons = el('div', { class: 'flex flex-wrap gap-2' });
                    const add = (label, act, danger) => { const b = el('button', { type: 'button', class: 'btn-link' + (danger ? ' text-red-600' : '') }, label); b.addEventListener('click', act); buttons.appendChild(b); };
                    add(t.slip, () => printSlip(bill));
                    if (bill.state === 'failed') {
                        add(t.retry, () => { retry(bill); });
                        add(t.back, () => { if (box.querySelector('[data-line]') && !confirm(t.backConfirm)) return; bringBack(bill); });
                        add(t.discard, () => { if (confirm(t.discardConfirm.replace(':no', bill.no))) { queue.remove(bill.id); draw(); } }, true);
                    }
                    li.append(text, buttons);
                    queueList.appendChild(li);
                });
            };

            // A refused answer is final for its id, so trying again needs a new one (the bill was never saved).
            const retry = (bill) => {
                const next = { ...bill, id: bill.final ? P.uuid() : bill.id, resolves: bill.final ? bill.id : undefined, state: 'waiting', error: '', final: false, tries: 0 };
                if (!queue.put(next)) return;
                if (next.id !== bill.id) queue.remove(bill.id);
                draw(); send();
            };

            const clearCounter = () => {
                box.innerHTML = '';
                form.querySelector('[data-party]').value = '';
                form.querySelector('[data-bill-dvalue]').value = '';
                const notes = form.querySelector('[name="notes"]'); if (notes) notes.value = '';
                const why = form.querySelector('[name="override_reason"]'); if (why) why.value = '';
                form.querySelector('[data-override]')?.setAttribute('hidden', '');
                autoPayInput.value = '1';
                uuidInput.value = P.uuid();
                refused.hidden = true;
                renumber(); recalc(); search.focus();
            };

            const bringBack = (bill) => {
                clearCounter();
                const d = bill.data;
                const kindInput = form.querySelector(`[data-kind][value="${d.kind}"]`); if (kindInput) kindInput.checked = true;
                form.querySelector('[data-party]').value = d.party_id || '';
                form.querySelector('[data-bill-dtype]').value = d.bill_discount_type;
                form.querySelector('[data-bill-dvalue]').value = d.bill_discount_value || '';
                const notes = form.querySelector('[name="notes"]'); if (notes) notes.value = d.notes || '';
                d.items.forEach((row) => addLine(row, false));
                autoPayInput.value = d.auto_pay ? '1' : '0';
                if (!d.auto_pay) d.payments.forEach((row, i) => {
                    const amount = pays()[i]; if (!amount) return;
                    amount.value = row.amount;
                    form.querySelector(`[name="payments[${i}][account_id]"]`).value = row.account_id;
                    amount.closest('[data-more-payment]')?.removeAttribute('hidden');
                });
                queue.remove(bill.id);
                recalc(); draw();
                window.scrollTo({ top: 0 });
            };

            // What the counter shows, as the bill the server will get (PosBillWriter).
            const collect = () => {
                const f = localTotals(), party = form.querySelector('[data-party]').value;
                const lines = [...box.querySelectorAll('[data-line]')];
                const value = (line, name) => line.querySelector(`[data-name="${name}"]`).value;
                // The price the lists read last give: the server shows whether they changed since.
                const listRate = (line) => {
                    const own = cat.prices ? P.rate(cat, value(line, 'item_id'), value(line, 'unit_id'), party || null, form.querySelector('[data-kind]:checked')?.value || '') : null;
                    return own ? P.taka(own.rate) : null;
                };
                const payments = pays().map((p, i) => ({ account_id: form.querySelector(`[name="payments[${i}][account_id]"]`).value, amount: digits(p.value).replace(/[,\s]/g, '') })).filter((p) => num(p.amount) > 0);
                const paid = payments.reduce((s, p) => s + paisa(p.amount), 0);
                const at = new Date().toISOString(), id = uuidInput.value;
                const no = 'OFF-' + at.slice(5, 7) + at.slice(8, 10) + '-' + id.slice(-4).toUpperCase();
                return {
                    id, no, at, state: 'waiting', error: '', tries: 0, total: f.total,
                    data: {
                        outlet_id: offline.outlet, device_time: at, device_total: P.taka(f.total), slip_no: no,
                        kind: form.querySelector('[data-kind]:checked')?.value || null, party_id: party || null,
                        notes: form.querySelector('[name="notes"]')?.value.trim() || null,
                        items: lines.map((line) => ({
                            item_id: value(line, 'item_id'), unit_id: value(line, 'unit_id'), qty: digits(value(line, 'qty')), rate: digits(value(line, 'rate')),
                            list_rate: listRate(line) || value(line, 'list_rate') || null, discount_type: value(line, 'discount_type'), discount_value: digits(value(line, 'discount_value')) || null,
                            ...(line.querySelector('[data-serials]')?.value ? { numbers: line.querySelector('[data-serials]').value } : {}), // batch 38 (M63.01)
                        })),
                        bill_discount_type: form.querySelector('[data-bill-dtype]').value, bill_discount_value: digits(form.querySelector('[data-bill-dvalue]').value) || null,
                        payments, auto_pay: autoPayInput.value === '1',
                    },
                    view: {
                        party: party ? (partyNames[party] || '') : '', subtotal: f.subtotal, discount: f.discount, vat: f.vat, season: window.HisabSeason?.given() ?? 0, // season: batch 38 (M62.05)
                        paid, change: Math.max(0, paid - f.total), due: Math.max(0, f.total - paid),
                        money: payments.map((p) => [accountNames[p.account_id] || '', paisa(p.amount)]),
                        lines: lines.map((line, i) => ({
                            name: (items[line.dataset.item]?.name || '') + (line.querySelector('[data-serials]')?.value.trim() ? ' (' + line.querySelector('[data-serials]').value.trim().split(/[\s,]+/).join(', ') + ')' : ''), qty: num(value(line, 'qty')), unit: items[line.dataset.item]?.units[value(line, 'unit_id')]?.label || '',
                            rate: paisa(value(line, 'rate')), amount: f.lines[i],
                        })),
                    },
                };
            };

            // The checks the server would make, for a bill it cannot see now. Returns a text, or null.
            const offlineProblem = (bill) => {
                if (bill.data.items.some((r) => num(r.qty) <= 0)) return t.badQty;
                if (!bill.data.party_id && bill.view.paid < bill.total) return t.walkIn;
                if (limit !== null && bill.view.subtotal > 0 && (bill.view.discount - (bill.view.season ?? 0)) * 10000 > (bill.view.subtotal - (bill.view.season ?? 0)) * Math.round(limit * 100)) return t.overLimit;
                if (queue.list().length >= offline.queue_max) return t.full;
                return null;
            };

            const refuse = (texts) => {
                refused.innerHTML = '';
                [...new Set(texts)].filter(Boolean).forEach((x) => refused.appendChild(el('p', {}, x)));
                refused.hidden = false; kept.hidden = true;
                refused.scrollIntoView({ block: 'nearest' });
            };

            const keepHere = () => {
                const bill = collect(), problem = offline.enabled ? offlineProblem(bill) : t.offlineOff;
                if (problem) { refuse([problem]); return; }
                if (!queue.put(bill)) { refuse([t.notKept]); return; }
                bill.data.items.forEach((r) => {
                    const i = items[r.item_id];
                    if (i && i.stocked) i.on_hand = String(Math.round((num(i.on_hand) - num(r.qty) * (i.units[r.unit_id]?.factor ?? P.BASE) / P.BASE) * 1000) / 1000);
                });
                kept.innerHTML = '';
                kept.appendChild(el('p', { class: 'font-medium' }, t.kept.replace(':no', bill.no).replace(':total', show(bill.total)) + (bill.view.change > 0 ? ' ' + t.giveBack.replace(':change', show(bill.view.change)) : '')));
                const slip = el('button', { type: 'button', class: 'btn-link !px-0' }, t.slip);
                slip.addEventListener('click', () => printSlip(bill));
                kept.appendChild(slip);
                kept.hidden = false;
                clearCounter(); draw();
                if (offline.auto_print) printSlip(bill);
            };

            // A plain slip for a bill that has no number yet; the receipt comes from the sale once it is sent.
            const printSlip = (bill) => {
                const esc = (x) => { const d = document.createElement('div'); d.textContent = x; return d.innerHTML; };
                const row = (a, b, strong) => `<tr${strong ? ' style="font-weight:700"' : ''}><td>${esc(a)}</td><td style="text-align:right">${esc(b)}</td></tr>`;
                const v = bill.view;
                const html = `<!doctype html><meta charset="utf-8"><title>${esc(bill.no)}</title><style>@page{margin:4mm}body{font:13px sans-serif;max-width:76mm;margin:0 auto}table{width:100%;border-collapse:collapse}td{padding:2px 0;vertical-align:top}hr{border:0;border-top:1px dashed #000}</style>`
                    + `<p style="text-align:center;margin:0"><b>${esc(offline.business_name)}</b><br>${esc(offline.outlet_name)}<br>${esc(t.slipTitle)} ${esc(bill.no)}<br>${esc(when(bill.at))}${v.party ? '<br>' + esc(v.party) : ''}</p><hr><table>`
                    + v.lines.map((l) => row(l.name + ' · ' + qtyText(l.qty) + ' ' + l.unit + ' × ' + show(l.rate), show(l.amount))).join('') + '</table><hr><table>'
                    + (v.discount ? row(t.sumDiscount, show(v.discount)) : '') + (v.vat ? row(t.sumVat, show(v.vat)) : '') + row(t.sumTotal, show(bill.total), true)
                    + v.money.map(([a, b]) => row(a, show(b))).join('') + (v.change ? row(t.sumChange, show(v.change), true) : '') + (v.due ? row(t.sumDue, show(v.due)) : '')
                    + `</table><hr><p style="text-align:center;margin:0">${esc(t.slipFoot)}</p>`;
                document.querySelector('[data-slip-frame]')?.remove();
                const frame = el('iframe', { 'data-slip-frame': '', title: t.slip, style: 'position:fixed;width:0;height:0;border:0' });
                frame.addEventListener('load', () => { frame.contentWindow.focus(); frame.contentWindow.print(); });
                frame.srcdoc = html;
                document.body.appendChild(frame);
            };

            // Read prices, stock and customers again; also renews the session cookies before sending.
            const readCatalogue = async (fresh) => {
                const r = await ask(offline.catalogue_url + (fresh ? '?fresh=1' : ''));
                if (!r.ok) { const e = new Error('refused'); e.status = r.status; throw e; }
                const found = await r.json();
                if (found.user_id !== offline.user) { const e = new Error('refused'); e.status = 401; throw e; }
                cat = found;
                if (r.headers.get('X-Hisab-Cached') === null) online = true;
                Object.entries(found.items).forEach(([id, i]) => items[id] = i);
            };
            const problemOf = (status) => status === 401 || status === 419 ? t.signIn : status === 404 ? t.otherBusiness : status === 403 ? t.noRight : t.serverTrouble;

            // Send the waiting bills, oldest first. One tab at a time; a bill sent twice is still saved once.
            const sendNow = async () => {
                const wait = queue.list().filter((b) => b.state === 'waiting');
                if (!offline.enabled && wait.length === 0) return;
                sending = true; note = '';
                try {
                    await readCatalogue(true);
                    for (let i = 0; i < wait.length; i += offline.batch) {
                        const part = wait.slice(i, i + offline.batch);
                        const r = await ask(offline.push_url, {
                            method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Business-Id': offline.business },
                            body: JSON.stringify({ pending_ops: wait.length, changes: part.map((b) => ({ entity: 'pos_bill', op: 'create', client_uuid: b.id, client_time: b.at, data: b.data, ...(b.resolves ? { resolves_client_uuid: b.resolves } : {}) })) }),
                        });
                        if (!r.ok) { note = problemOf(r.status); break; }
                        const answers = new Map(((await r.json()).results || []).map((x) => [String(x.client_uuid || x.op_id).toLowerCase(), x]));
                        part.forEach((bill) => {
                            const a = answers.get(bill.id.toLowerCase());
                            if (!a) return;
                            if (a.status === 'applied' || a.status === 'duplicate') { queue.remove(bill.id); return; }
                            const later = LATER.includes(a.error_code) && (bill.tries || 0) < 5;
                            const texts = a.errors ? Object.values(a.errors).flat() : [a.error];
                            const { owner, ...rest } = bill;
                            queue.put({ ...rest, state: later ? 'waiting' : 'failed', final: !LATER.includes(a.error_code), tries: (bill.tries || 0) + 1, error: texts.filter(Boolean).join(' ') || t.serverTrouble });
                        });
                    }
                } catch (e) {
                    if (e.status) { online = true; note = problemOf(e.status); } else { online = false; }
                }
                sending = false; draw();
            };
            const send = () => {
                if (sending) return;
                if (navigator.locks) navigator.locks.request('hisab-pos-send', { ifAvailable: true }, (lock) => lock ? sendNow() : null);
                else sendNow();
            };

            queueCard.querySelector('[data-queue-send]').addEventListener('click', send);
            netButton.addEventListener('click', () => queueCard.hidden ? send() : queueCard.scrollIntoView({ block: 'nearest' }));
            window.addEventListener('online', () => { online = true; draw(); send(); });
            window.addEventListener('offline', () => { online = false; draw(); });
            window.addEventListener('storage', draw);
            setInterval(() => { if (!online || queue.list().some((b) => b.state === 'waiting')) send(); }, offline.retry_seconds * 1000);
            setInterval(() => { if (online && !sending) readCatalogue(false).catch(() => {}); }, offline.catalogue_minutes * 60000);
            if (offline.enabled && 'serviceWorker' in navigator && window.isSecureContext) {
                navigator.serviceWorker.register(offline.worker_url, { scope: offline.worker_scope }).catch(() => {});
                // Signing out here also forgets the kept page: the next person sees only their own.
                document.querySelectorAll('form[action$="/logout"]').forEach((f) => f.addEventListener('submit', () => navigator.serviceWorker.controller?.postMessage('forget')));
            }

            // ---- Keys and save --------------------------------------------
            const saveNow = async () => {
                const body = () => { const d = new FormData(form); d.delete('_token'); return d; };
                const post = () => ask(form.action, { method: 'POST', body: body() });
                let r;
                try {
                    r = await post();
                    // The page is older than the sign-in: renew the cookies once and try again.
                    if (r.status === 419) { await readCatalogue(true); r = await post(); }
                } catch (e) {
                    if (e.status) { refuse([problemOf(e.status)]); return; }
                    online = false; keepHere(); return;
                }
                online = true;
                const d = await r.json().catch(() => null);
                if (r.ok && d?.url) { clearCounter(); window.location = d.url; return 'left'; }
                if (r.status === 401 || r.status === 419) { refuse([t.signIn]); return; }
                refuse(d?.errors ? Object.values(d.errors).flat() : [d?.message || t.serverTrouble]);
                if (d?.errors?.override_reason) {
                    // M10.06: over the credit limit; people who may approve write why and save again.
                    form.querySelector('[data-override]')?.removeAttribute('hidden');
                    form.querySelector('[name="override_reason"]')?.focus();
                }
            };
            form.addEventListener('submit', (e) => {
                if (!box.querySelector('[data-line]')) { e.preventDefault(); searchError.textContent = t.noLines; searchError.hidden = false; search.focus(); return; }
                e.preventDefault();
                if (saving) return;
                saving = true;
                const button = form.querySelector('[data-save]');
                button.disabled = true; refused.hidden = true; kept.hidden = true;
                const done = (left) => { if (left === 'left') return; saving = false; button.disabled = false; draw(); };
                // Known to be offline: keep it at once instead of letting the customer wait.
                if (!navigator.onLine) { online = false; keepHere(); done(); return; }
                saveNow().then(done, () => { refuse([t.serverTrouble]); done(); });
            });
            // Back from the receipt: the page may come back as it was left; it is ready for the next bill.
            window.addEventListener('pageshow', (e) => { if (e.persisted) { saving = false; form.querySelector('[data-save]').disabled = false; draw(); } });
            // Enter in a box does not save the bill by itself (only F9 or Ctrl+Enter, or the button).
            form.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey && e.target.matches('input:not([data-search])')) e.preventDefault();
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'F2') { e.preventDefault(); search.focus(); search.select(); }
                else if (e.key === 'F4') { e.preventDefault(); form.querySelector('[data-party]').focus(); }
                else if (e.key === 'F8') { e.preventDefault(); pays()[0].focus(); pays()[0].select(); }
                else if (e.key === 'F9' || (e.key === 'Enter' && (e.ctrlKey || e.metaKey))) { e.preventDefault(); form.requestSubmit(); }
            });

            oldLines.forEach((row) => addLine(row, false));
            renumber();
            recalc();
            draw();
            readCatalogue(false).then(() => { if (queue.list().some((b) => b.state === 'waiting')) send(); }, () => { online = navigator.onLine && online; }).then(draw);
        })();
    </script>
    @include('eid_seasons::partials.fill', ['to' => 'pos']) {{-- batch 38 (M62.05) --}}
</x-layouts.panel>
