{{--
    M14.06 The parts of the counter that must work without the server, as
    window.HisabPos: bill figures (the same rounding as SaleBuilder, the
    discount spread and VatMath), the price of an item from the catalogue
    (the order of PosPrices), and the queue of bills waiting in this
    browser. Plain JavaScript with no page elements, so the shift page can
    use the queue too. Written by hand (batch 10). No variables needed.
--}}
<script>
    window.HisabPos = (() => {
        const BASE = 1000000; // factor of the base unit
        const digits = (s) => String(s ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
        const num = (v) => { const n = parseFloat(digits(v).replace(/[,\s]/g, '')); return Number.isFinite(n) ? n : 0; };
        const paisa = (taka) => Math.round(num(taka) * 100);
        const taka = (p) => (p / 100).toFixed(2);

        // a × b ÷ c, whole number, half up (Num::mulDiv).
        const mulDiv = (a, b, c) => {
            const p = a * b, q = Math.floor(p / c);
            return q + ((p - q * c) * 2 >= c ? 1 : 0);
        };

        // A discount typed as an amount or a percent of a base, in paisa (SaleBuilder::discount).
        const discount = (type, value, base) => String(value ?? '').trim() === '' ? 0
            : (type === 'percent' ? mulDiv(base, Math.round(num(value) * 100), 10000) : paisa(value));

        // The bill discount over the lines, whole paisa, the last line with a weight takes the rest (SaleBuilder::spread).
        const spread = (amount, weights) => {
            const shares = weights.map(() => 0), sum = weights.reduce((a, b) => a + b, 0);
            if (amount <= 0 || sum <= 0) return shares;
            let last = -1, given = 0;
            weights.forEach((w, i) => { if (w > 0) last = i; });
            for (let i = 0; i < weights.length; i++) {
                if (i === last) { shares[i] = amount - given; break; }
                shares[i] = mulDiv(amount, weights[i], sum);
                given += shares[i];
            }
            return shares;
        };

        // rows: [{qty, rate, discount_type, discount_value, vat (hundredths of a percent)}] → figures in paisa.
        const totals = (rows, billType, billValue, vatInclusive) => {
            const lines = rows.map((r) => {
                const amount = mulDiv(Math.round(num(r.qty) * 1000), paisa(r.rate), 1000);
                return { amount, own: Math.min(amount, Math.max(0, discount(r.discount_type, r.discount_value, amount))), vat: r.vat || 0 };
            });
            const subtotal = lines.reduce((s, l) => s + l.amount, 0);
            const after = lines.map((l) => l.amount - l.own);
            const left = after.reduce((s, a) => s + a, 0);
            const bill = Math.min(left, Math.max(0, discount(billType, billValue, left)));
            const shares = spread(bill, after);
            let vat = 0;
            lines.forEach((l, i) => {
                const net = after[i] - shares[i];
                if (l.vat > 0 && net > 0) vat += vatInclusive ? mulDiv(net, l.vat, 10000 + l.vat) : mulDiv(net, l.vat, 10000);
            });
            const off = subtotal - left + bill;
            return { subtotal, discount: off, vat, total: subtotal - off + (vatInclusive ? 0 : vat), lines: after };
        };

        // The price of an item in a unit, in paisa: customer's lists, the lists of the kind, the item's own price (PosPrices::rate).
        const rate = (cat, itemId, unitId, partyId, kind) => {
            const item = cat.items[itemId];
            const want = item?.units[unitId]?.factor;
            if (!want) return null;
            const prices = cat.prices || { lists: {}, order: {}, parties: {} };
            const ids = [...((partyId && prices.parties[partyId]) || []), ...(prices.order[kind] || [])];
            for (const id of ids) {
                const of = prices.lists[id]?.rates[itemId];
                if (!of) continue;
                let p = null;
                if (of[unitId]) {
                    p = of[unitId];
                } else {
                    const units = Object.keys(of).filter((u) => item.units[u]);
                    const from = units.find((u) => item.units[u].factor === BASE) ?? units[0];
                    if (from) p = mulDiv(of[from], want, item.units[from].factor);
                }
                if (p > 0) return { rate: p, name: prices.lists[id].name };
            }
            if (item.sell === null || item.sell === undefined) return null;
            const own = item.prices?.[unitId] ?? mulDiv(item.sell, want, BASE); // a unit with a price of its own: batch 46 (M83.03)
            return own > 0 ? { rate: own, name: null } : null;
        };

        const uuid = () => {
            if (window.crypto?.randomUUID) return crypto.randomUUID();
            const b = crypto.getRandomValues(new Uint8Array(16));
            b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
            const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
            return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
        };

        // The bills waiting in this browser, one key each, so two open tabs never overwrite each other.
        const ROOT = 'hisab.pos.bill.';
        const all = () => {
            const out = [];
            try {
                for (let i = 0; i < localStorage.length; i++) {
                    const key = localStorage.key(i);
                    if (!key.startsWith(ROOT)) continue;
                    const [business, outlet, user, id] = key.slice(ROOT.length).split('.');
                    try { out.push({ ...JSON.parse(localStorage.getItem(key)), id, owner: { business, outlet, user } }); } catch (e) { /* a broken row is skipped */ }
                }
            } catch (e) { /* storage is switched off in this browser */ }
            return out.sort((a, b) => String(a.at).localeCompare(String(b.at)));
        };
        const queue = (business, outlet, user) => {
            const key = (id) => `${ROOT}${business}.${outlet}.${user}.${id}`;
            const mine = (b) => b.owner.business === business && b.owner.outlet === outlet && b.owner.user === user;
            return {
                list: () => all().filter(mine),
                // Bills other people made in this browser at this outlet: they go when that person signs in here.
                others: () => all().filter((b) => b.owner.business === business && b.owner.outlet === outlet && b.owner.user !== user).length,
                put: (bill) => {
                    const { id, owner, ...rest } = bill;
                    try { localStorage.setItem(key(id), JSON.stringify(rest)); return localStorage.getItem(key(id)) !== null; } catch (e) { return false; }
                },
                remove: (id) => { try { localStorage.removeItem(key(id)); } catch (e) { /* nothing to do */ } },
            };
        };
        const waitingAt = (business, outlet) => all().filter((b) => b.owner.business === business && b.owner.outlet === outlet).length;

        return { BASE, digits, num, paisa, taka, mulDiv, discount, spread, totals, rate, uuid, queue, waitingAt };
    })();
</script>
