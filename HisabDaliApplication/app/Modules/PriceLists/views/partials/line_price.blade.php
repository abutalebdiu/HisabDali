{{--
    M12.06, M12.01, M12.07 The price of a line follows its unit, on the forms of a sale and of a quotation or order: from a price list, else
    the product's own price for that unit (a bag of 50 kg is not sold for the price of a kilo). A price somebody typed is never changed. When the
    page cannot ask, the field is left empty and the server writes the price (PriceBook::fill). Put it before the page's own script, which calls
    window.HisabLinePrice. Added by hand (batch 47).
--}}
<script>
    /* opts: url, party(), date(), source(line, name of the list or ''), changed() */
    window.HisabLinePrice = (opts) => {
        const digits = (v) => String(v ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '');
        const paisa = (v) => Math.round((parseFloat(digits(v)) || 0) * 100);
        const itemOf = (line) => line.querySelector('[data-item]').value;
        const unitOf = (line) => line.querySelector('[data-unit]').value;
        const rateOf = (line) => line.querySelector('[data-rate]');
        // Empty, or as the page wrote it.
        const ours = (rate) => rate.value === '' || (rate.dataset.auto !== undefined && rate.value === rate.dataset.auto);
        const put = (line, value, list) => {
            const rate = rateOf(line);
            rate.value = value ?? '';
            if (rate.value === '') delete rate.dataset.auto; else rate.dataset.auto = rate.value;
            opts.source(line, list || '');
        };
        const ask = (item, unit) => !opts.url ? Promise.resolve(null)
            : fetch(opts.url + '?' + new URLSearchParams({ item_id: item, unit_id: unit, party_id: opts.party() || '', date: opts.date() || '' }), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then((r) => r.ok ? r.json() : null)
                .then((d) => d && (d.rate ?? d.own ?? null) !== null ? { rate: d.rate ?? d.own, list: d.rate ? d.list_name : '' } : null)
                .catch(() => null);
        // The price of the item in its unit, for this person and day; never over a typed one.
        const look = (line) => {
            const [item, unit] = [itemOf(line), unitOf(line)];
            if (!item || !ours(rateOf(line))) return Promise.resolve();
            return ask(item, unit).then((d) => {
                if (!d || !ours(rateOf(line)) || itemOf(line) !== item || unitOf(line) !== unit) return;
                put(line, d.rate, d.list);
                opts.changed();
            });
        };
        // The unit whose price stands in the field.
        const start = (line) => { line.dataset.pricedUnit = unitOf(line); };
        const unit = (line) => {
            const [item, was, now, typed] = [itemOf(line), line.dataset.pricedUnit || '', unitOf(line), rateOf(line).value];
            start(line);
            const follow = () => { put(line, '', ''); opts.changed(); return look(line); };
            if (!item || was === now) return Promise.resolve();
            if (ours(rateOf(line))) return follow();
            // A form that came back or was saved before: was that the price of the unit it had?
            return !was ? Promise.resolve() : ask(item, was).then((d) => d && paisa(d.rate) === paisa(typed) && rateOf(line).value === typed && unitOf(line) === now ? follow() : undefined);
        };
        return { ours, put, look, start, unit };
    };
</script>
