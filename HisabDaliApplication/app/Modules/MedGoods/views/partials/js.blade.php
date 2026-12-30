{{-- M83.03 window.HisabMeds, used by the script of the counter (pos::pos.screen). What it shows comes with the items (MedGoods\Support\CounterWords), so it works without internet too. Added by hand (batch 46). --}}
<script>
    window.HisabMeds = (() => {
        const t = @js(['others' => __('med_goods.pos.others'), 'different' => __('med_goods.pos.different'), 'none' => __('med_goods.pos.none'), 'ask' => __('med_goods.ask_line'), 'empty' => __('med_goods.pos.no_others'), 'piece' => __('med_goods.units.piece'), 'strip' => __('med_goods.units.strip')]);
        const bn = @js(app()->getLocale() === 'bn');
        const local = (n) => { const s = String(Math.round(n * 1000) / 1000); return bn ? s.replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : s; };
        const el = (tag, cls, text) => { const e = document.createElement(tag); e.className = cls; e.textContent = text; return e; };
        const here = (info) => Number(info.on_hand ?? 0) > 0;
        // The one others were asked for, while its list is shown.
        let of = null;

        // Pieces as strips and pieces; null: no medicine, the counter says it its own way.
        const stock = (info) => {
            if (info.generic === undefined) return null;
            const n = Number(info.on_hand ?? 0), strips = info.strip ? Math.floor(Math.abs(n) / info.strip) : 0, rest = Math.abs(n) - strips * (info.strip ?? 0);
            return (n < 0 ? '−' : '') + [strips ? local(strips) + ' ' + t.strip : '', rest || !strips ? local(rest) + ' ' + t.piece : ''].filter(Boolean).join(' ');
        };

        // What is in the shop first; what starts with the letters typed before what only has them.
        const sort = (items, ids, q) => {
            of = null;
            const rank = (i) => (here(i) ? 0 : 2) + (i.name.toLowerCase().startsWith(q) ? 0 : 1);
            return ids.map((id, at) => [id, at]).sort((a, b) => rank(items[a[0]]) - rank(items[b[0]]) || a[1] - b[1]).map((x) => x[0]);
        };

        // The same generic: same strength and form first, then the others, each time what is in the shop on top.
        const others = (items, id) => {
            const me = of = items[id];
            const rank = (i) => (i.strength === me.strength ? 0 : 2) + (here(i) ? 0 : 1);
            return Object.keys(items).filter((x) => x !== id && me.generic && items[x].generic === me.generic).sort((a, b) => rank(items[a]) - rank(items[b])).slice(0, 12);
        };

        const button = (id, show) => {
            const b = el('button', 'btn-link !px-0 text-sm', t.others);
            b.type = 'button'; b.dataset.others = '';
            b.addEventListener('mousedown', (e) => { e.preventDefault(); e.stopPropagation(); show(id); });
            b.addEventListener('click', (e) => { if (e.detail === 0) show(id); });
            return b;
        };

        // A row of the search: generic, strength, company and shelf; nothing left: the way to other brands.
        const row = (li, id, info, show) => {
            if (info.generic === undefined) return;
            const box = li.firstChild;
            box.appendChild(el('span', 'block text-xs text-gray-600', info.about));
            const line = el('span', 'block text-xs ' + (here(info) ? 'text-emerald-700' : 'text-amber-800'), here(info) ? stock(info) : t.none);
            box.appendChild(line);
            if (of && of.strength !== info.strength) box.appendChild(el('span', 'inline-block rounded bg-amber-100 px-1 text-xs text-amber-900', t.different));
            if (of && !li.previousSibling) box.prepend(el('span', 'mb-1 block text-xs text-gray-600', t.ask));
            if (!of && !here(info) && info.generic) box.appendChild(button(id, show));
        };

        // A line of the bill: piece, strip or box by one tap.
        const add = (line, info, show) => {
            if (info.generic === undefined) return;
            const title = line.querySelector('[data-hint]').parentNode;
            title.insertBefore(el('p', 'text-xs text-gray-600', info.about), title.children[1]);
            if (!here(info) && info.generic) title.appendChild(button(line.dataset.item, show));
            const keys = Object.entries(info.unit_keys);
            if (keys.length < 2) return;
            const select = line.querySelector('[data-unit]'), box = el('div', 'col-span-12 flex gap-2', '');
            const mark = () => box.querySelectorAll('button').forEach((b) => { const on = b.dataset.key === select.value; b.className = 'min-h-10 rounded-lg border px-4 ' + (on ? 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' : 'border-gray-300 bg-white'); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
            keys.forEach(([id, label]) => {
                const b = el('button', '', label);
                b.type = 'button'; b.dataset.key = id;
                b.addEventListener('click', () => { select.value = id; select.dispatchEvent(new Event('change', { bubbles: true })); });
                box.appendChild(b);
            });
            select.addEventListener('change', mark);
            line.insertBefore(box, line.children[1]);
            mark();
        };

        return { stock, sort, others, row, add, empty: t.empty };
    })();
</script>
