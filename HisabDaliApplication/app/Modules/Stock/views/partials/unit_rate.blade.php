{{--
    M09.02, M11.01 What goods cost to buy, on a form with a line for each: the units of the product and the price offered, which follows the unit
    (a bag of 50 kg is not offered at the price of a kilo) while a price that somebody typed stays. Put it before the page's own script, which calls
    window.HisabUnitRate(line, items, changed) for each line; items: id => {units, factors, unit, rate}. Added by hand (batch 47).
--}}
<script>
    window.HisabUnitRate = (line, items, changed) => {
        const [item, unit, rate] = [line.querySelector('[data-item]'), line.querySelector('[data-unit]'), line.querySelector('[data-rate]')];
        if (! item || ! unit) return;
        const num = (v) => parseFloat(String(v ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, ''));
        // The price of the product in one of its units, with the four decimals the field takes.
        const offered = (unitId) => {
            const info = items[item.value];
            if (! info || info.rate === '') return '';
            const [to, from] = [info.factors[unitId], info.factors[info.unit]];
            return unitId === info.unit || ! to || ! from ? info.rate : String(Math.round(parseFloat(info.rate) * to / from * 10000) / 10000);
        };
        const written = () => rate.value === '' || (rate.dataset.auto !== undefined && rate.value === rate.dataset.auto);
        const put = (value) => { rate.value = value; rate.dataset.auto = value; };
        line.dataset.pricedUnit = unit.value;
        unit.addEventListener('change', () => {
            const was = line.dataset.pricedUnit;
            line.dataset.pricedUnit = unit.value;
            // Also on a form that came back or an old paper: it is the price of the unit it had.
            if (rate && item.value && was !== '' && (written() || (offered(was) !== '' && num(rate.value) === parseFloat(offered(was))))) put(offered(unit.value));
            changed?.();
        });
        item.addEventListener('change', () => {
            const info = items[item.value];
            unit.innerHTML = '';
            if (! info) return;
            Object.entries(info.units).forEach(([id, label]) => {
                const o = document.createElement('option');
                o.value = id; o.textContent = label; o.selected = id === info.unit;
                unit.appendChild(o);
            });
            line.dataset.pricedUnit = unit.value;
            // The price the page offered for the last product goes with it.
            if (rate && written()) put(info.rate);
            changed?.();
        });
    };
</script>
