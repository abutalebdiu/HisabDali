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

    Needs: $outlet, $outlets, $items, $parties, $accounts, $kind, $kinds,
    $limit, $maxLines, $maxPayments.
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
        </div>
    </div>

    <form method="POST" action="{{ route('panel.pos.store', $outlet) }}" class="grid gap-4 lg:grid-cols-3" novalidate data-pos-form>
        @csrf
        <input type="hidden" name="auto_pay" value="{{ $autoPay }}" data-auto-pay>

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
                <x-form.select name="party_id" :label="__('pos.customer').' (F4)'" :value="old('party_id')" :options="$parties" :help="__('pos.walk_in_help')" data-party />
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

    <script>
        (() => {
            const items = @json($items);
            const oldLines = @json($oldItems);
            const maxLines = {{ (int) $maxLines }};
            const bn = @json(app()->getLocale() === 'bn');
            const rateUrl = @json(route('panel.pos.rate', $outlet));
            const quoteUrl = @json(route('panel.pos.quote', $outlet));
            const dtypes = @json($discountTypes);
            const t = @json([
                'unit' => __('pos.unit'), 'qty' => __('pos.qty'), 'rate' => __('pos.rate'), 'discount' => __('pos.line_discount'),
                'remove' => __('pos.remove'), 'less' => __('pos.less'), 'more' => __('pos.more'), 'stock' => __('pos.in_stock'),
                'fromList' => __('pos.from_list'), 'notFound' => __('pos.not_found'), 'tooMany' => __('pos.errors.too_many_lines', ['max' => Display::number($maxLines)]),
                'noLines' => __('pos.errors.no_lines'), 'code' => __('pos.code'),
            ]);
            const form = document.querySelector('[data-pos-form]');
            const box = form.querySelector('[data-lines]');
            const search = form.querySelector('[data-search]');
            const results = form.querySelector('[data-results]');
            const searchError = form.querySelector('[data-search-error]');
            const autoPayInput = form.querySelector('[data-auto-pay]');
            const pays = () => [...form.querySelectorAll('[data-pay]')];

            const digits = (s) => String(s ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
            const num = (v) => { const n = parseFloat(digits(v).replace(/[,\s]/g, '')); return Number.isFinite(n) ? n : 0; };
            const paisa = (taka) => Math.round(taka * 100);
            const local = (s) => bn ? String(s).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : String(s);
            const show = (p) => {
                const [w, f] = (Math.abs(p) / 100).toFixed(2).split('.');
                const g = w.length > 3 ? w.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + w.slice(-3) : w;
                return (p < 0 ? '-' : '') + '৳' + local(g + '.' + f);
            };
            const qtyText = (q) => local(String(Math.round(q * 1000) / 1000));
            const discountOf = (type, value, base) => type === 'percent' ? Math.round(base * Math.min(num(value), 100) / 100) : paisa(num(value));
            const el = (tag, attrs = {}, text = null) => {
                const e = document.createElement(tag);
                Object.entries(attrs).forEach(([k, v]) => k === 'class' ? e.className = v : e.setAttribute(k, v));
                if (text !== null) e.textContent = text;
                return e;
            };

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
                    .then((d) => {
                        if (!d || d.rate === null || !ownRate(rate) || line.querySelector('[data-unit]').value !== unitId) return;
                        rate.value = d.rate; rate.dataset.auto = d.rate;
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
                if (info.stocked && info.on_hand !== null) sub.push(t.stock.replace(':qty', qtyText(num(info.on_hand)) + ' ' + (info.units[info.unit]?.label ?? '')));
                title.appendChild(el('p', { class: 'text-xs text-gray-500' }, sub.join(' · ')));
                title.appendChild(el('p', { class: 'text-xs text-emerald-700', 'data-hint': '' }, ''));
                const remove = el('button', { type: 'button', class: 'btn-link text-red-600 !px-1', 'aria-label': t.remove + ': ' + info.name, 'data-remove': '' }, '✕');
                head.append(title, remove);
                line.appendChild(head);

                const hidden = el('input', { type: 'hidden', 'data-name': 'item_id', value: row.item_id });
                line.appendChild(hidden);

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
                    rate.value = (info.sell * (info.units[unitId]?.factor ?? 1000000) / 1000000 / 100).toFixed(2);
                    rate.dataset.auto = rate.value;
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
                        if (info.sell !== null) { rate.value = (info.sell * (info.units[e.target.value]?.factor ?? 1000000) / 1000000 / 100).toFixed(2); rate.dataset.auto = rate.value; }
                        line.querySelector('[data-hint]').textContent = '';
                    }
                    fetchRate(line);
                }
                recalc();
            });

            // ---- Search and scan -----------------------------------------
            let found = [], active = -1;
            const norm = (s) => digits(s).trim().toLowerCase();
            const closeResults = () => { results.hidden = true; results.innerHTML = ''; found = []; active = -1; };
            const pick = (id) => { addLine({ item_id: id }, true); search.value = ''; closeResults(); search.focus(); };
            const drawResults = () => {
                results.innerHTML = '';
                found.forEach((id, i) => {
                    const info = items[id];
                    const li = el('li', { role: 'option', class: 'px-3 py-2 cursor-pointer flex justify-between gap-2 ' + (i === active ? 'bg-emerald-50' : 'hover:bg-gray-50'), 'aria-selected': i === active ? 'true' : 'false' });
                    li.appendChild(el('span', {}, info.name + (info.code ? ' · ' + info.code : '')));
                    if (info.sell !== null) li.appendChild(el('span', { class: 'text-gray-500 text-sm' }, show(info.sell)));
                    li.addEventListener('mousedown', (ev) => { ev.preventDefault(); pick(id); });
                    results.appendChild(li);
                });
                results.hidden = found.length === 0;
            };
            search.addEventListener('input', () => {
                searchError.hidden = true;
                const q = norm(search.value);
                if (q === '') { closeResults(); return; }
                found = Object.keys(items).filter((id) => {
                    const i = items[id];
                    return i.code.toLowerCase().startsWith(q) || i.name.toLowerCase().includes(q) || i.name_en.toLowerCase().includes(q);
                }).slice(0, 8);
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
                    // A scanner types the exact code: that item first.
                    const exact = Object.keys(items).find((id) => items[id].code !== '' && items[id].code.toLowerCase() === q);
                    if (exact) { pick(exact); return; }
                    if (active >= 0 && found[active]) { pick(found[active]); return; }
                    searchError.textContent = t.notFound.replace(':text', search.value); searchError.hidden = false;
                    search.select();
                }
            });
            search.addEventListener('blur', () => setTimeout(closeResults, 150));

            // ---- Sums, money and the server's quote ------------------------
            let serverTotal = null, quoteTimer = null, quoteSeq = 0;
            const localTotals = () => {
                let subtotal = 0, own = 0;
                box.querySelectorAll('[data-line]').forEach((line) => {
                    const amount = Math.round(num(line.querySelector('[data-qty]').value) * paisa(num(line.querySelector('[data-rate]').value)));
                    const d = Math.min(amount, discountOf(line.querySelector('[data-dtype]').value, line.querySelector('[data-dvalue]').value, amount));
                    subtotal += amount; own += d;
                    line.querySelector('[data-amount]').textContent = amount > 0 ? show(amount - d) : '—';
                });
                const bill = Math.min(subtotal - own, discountOf(form.querySelector('[data-bill-dtype]').value, form.querySelector('[data-bill-dvalue]').value, subtotal - own));
                return { subtotal, discount: own + bill, vat: 0, total: subtotal - own - bill };
            };
            const set = (k, v) => form.querySelector(`[data-sum="${k}"]`).textContent = v === null ? '—' : show(v);
            const money = (total) => {
                if (autoPayInput.value === '1') {
                    pays().forEach((p, i) => { if (i > 0) p.value = ''; });
                    pays()[0].value = total > 0 ? (total / 100).toFixed(2) : '';
                }
                let paid = 0;
                pays().forEach((p) => paid += paisa(num(p.value)));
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
                            const p = (v) => paisa(num(v));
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
                set('subtotal', any ? s.subtotal : null); set('discount', any ? s.discount : null); set('total', any ? s.total : null);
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

            // ---- Keys and save --------------------------------------------
            let saving = false;
            form.addEventListener('submit', (e) => {
                if (!box.querySelector('[data-line]')) { e.preventDefault(); searchError.textContent = t.noLines; searchError.hidden = false; search.focus(); return; }
                if (saving) { e.preventDefault(); return; }
                saving = true;
                form.querySelector('[data-save]').disabled = true;
            });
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
        })();
    </script>
</x-layouts.panel>
