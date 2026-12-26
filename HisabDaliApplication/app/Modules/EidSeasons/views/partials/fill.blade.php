{{--
    M62.05 At the counter and on the common sale form: the discount of the season stands in the discount box of a line by itself, with its
    words, and one press takes it off. The server works it out again (SeasonPrices). $to: pos or sale. After the page's own script. Without a
    season, and for every other business, nothing is written here. Added by hand (batch 38).
--}}
@php $eid = \App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M62') ? \App\Modules\EidSeasons\Support\SeasonPrices::forPage(\App\Support\Access\CurrentBusiness::get()) : null; @endphp
@if ($eid !== null)
    <script>
        (() => {
            const eid = @js(['rules' => $eid['rules'], 'items' => (object) $eid['items'], 'units' => (object) $eid['units']]);
            const again = @js(old('items') !== null);
            const words = @js(['off' => __('eid_seasons.take_off'), 'on' => __('eid_seasons.put_on')]);
            const form = document.querySelector('[data-pos-form], [data-sale-form]');
            const box = form.querySelector('[data-lines]');
            const digits = (v) => String(v ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '');
            const num = (v) => { const n = parseFloat(digits(v)); return Number.isFinite(n) ? n : 0; };
            const day = () => form.querySelector('[name="voucher_date"]')?.value || new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' });
            const itemOf = (line) => line.querySelector('[data-item]')?.value || line.dataset.item || '';
            const ruleOf = (line) => (eid.items[itemOf(line)] || []).map((i) => eid.rules[i]).find((r) => r.from <= day() && day() <= r.to) || null;
            const amountOf = (line) => Math.round(Math.round(num(line.querySelector('[data-qty]').value) * 1000) * Math.round(num(line.querySelector('[data-rate]').value) * 100) / 1000);
            // What it takes off this line, in paisa, as the server does.
            const offOf = (line, rule) => {
                if (rule.kind === 'percent') return Math.round(amountOf(line) * Math.round(num(rule.percent) * 100) / 10000);
                const factor = eid.units[itemOf(line)]?.[line.querySelector('[data-unit]').value] ?? 1000000;
                return Math.min(amountOf(line), Math.round(rule.off * Math.round(Math.round(num(line.querySelector('[data-qty]').value) * 1000) * factor / 1000000) / 1000));
            };
            const wanted = (line, rule) => rule.kind === 'percent' ? ['percent', rule.percent] : ['amount', offOf(line, rule) > 0 ? (offOf(line, rule) / 100).toFixed(2) : ''];
            let busy = false;
            const tell = (line) => { busy = true; line.querySelector('[data-dvalue]').dispatchEvent(new Event('input', { bubbles: true })); busy = false; };
            const note = (line, rule) => {
                let p = line.querySelector('[data-eid]');
                if (!p) { p = document.createElement('p'); p.dataset.eid = ''; p.className = 'col-span-full text-xs text-emerald-700'; p.append(document.createElement('span'), document.createElement('button')); p.lastChild.type = 'button'; p.lastChild.className = 'ml-2 underline'; line.appendChild(p); }
                p.hidden = !rule;
                if (rule) { p.firstChild.textContent = rule.words; p.lastChild.textContent = line.dataset.eidOff === itemOf(line) ? words.on : words.off; }
            };
            const fill = (line, first) => {
                const type = line.querySelector('[data-dtype]'), value = line.querySelector('[data-dvalue]'), rule = ruleOf(line);
                const filled = line.dataset.eidAuto !== undefined && line.dataset.eidAuto === type.value + '|' + value.value;
                if (line.dataset.eidItem !== itemOf(line)) { line.dataset.eidItem = itemOf(line); if (filled) { value.value = ''; delete line.dataset.eidAuto; } delete line.dataset.eidOff; }
                note(line, rule);
                if (!rule || line.dataset.eidOff === itemOf(line)) { if (line.dataset.eidAuto !== undefined && line.dataset.eidAuto === type.value + '|' + value.value) { value.value = ''; delete line.dataset.eidAuto; tell(line); } return; }
                const [t, v] = wanted(line, rule);
                if (first && again) { // a form that came back: as it was typed
                    if (type.value === t && num(value.value) === num(v) && value.value !== '') line.dataset.eidAuto = type.value + '|' + value.value; else { line.dataset.eidOff = value.value === '' ? itemOf(line) : ''; note(line, rule); }
                    return;
                }
                if (value.value !== '' && !(line.dataset.eidAuto !== undefined && line.dataset.eidAuto === type.value + '|' + value.value)) return; // typed by hand
                if (type.value === t && value.value === v) return;
                type.value = t; value.value = v; line.dataset.eidAuto = t + '|' + v;
                tell(line);
            };
            const all = (first = false) => { if (!busy) box.querySelectorAll('[data-line]').forEach((line) => fill(line, first)); };
            box.addEventListener('click', (e) => {
                if (!e.target.closest('[data-eid] button')) return;
                const line = e.target.closest('[data-line]');
                if (line.dataset.eidOff === itemOf(line)) { delete line.dataset.eidOff; line.querySelector('[data-dvalue]').value = ''; } else { line.dataset.eidOff = itemOf(line); }
                fill(line, false);
            });
            form.addEventListener('change', () => all());
            form.addEventListener('click', () => setTimeout(all)); // + and − of a line
            form.addEventListener('input', (e) => { if (!busy) { if (e.target.matches('[data-dvalue]') && e.target.value === '') { const line = e.target.closest('[data-line]'); line.dataset.eidOff = itemOf(line); delete line.dataset.eidAuto; } all(); } });
            new MutationObserver(() => all()).observe(box, { childList: true });
            // How much of the discounts on the bill is the season's: it does not count against the seller's own limit.
            window.HisabSeason = { given: () => [...box.querySelectorAll('[data-line]')].reduce((sum, line) => {
                const rule = ruleOf(line), amount = amountOf(line), v = num(line.querySelector('[data-dvalue]').value);
                const own = Math.min(amount, line.querySelector('[data-dtype]').value === 'percent' ? Math.round(amount * Math.round(v * 100) / 10000) : Math.round(v * 100));
                return rule ? sum + Math.min(own, offOf(line, rule)) : sum;
            }, 0) };
            all(true);
        })();
    </script>
@endif
