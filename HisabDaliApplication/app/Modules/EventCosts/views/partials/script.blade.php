{{-- M68.04 Shows only the parts of the form of a cost that belong to its kind and to how it is paid; adds up the rows of a bazar. The form works without it. Added by hand (batch 40). --}}
<script>
    (() => { const form = document.querySelector('[data-event-cost]'); if (! form) return;
        const of = (name) => form.querySelector('input[name="' + name + '"]:checked')?.value;
        const num = (v) => parseFloat(v.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
        const fit = () => {
            form.querySelectorAll('[data-only]').forEach((b) => { b.hidden = ! b.dataset.only.split(' ').includes(of('kind')); });
            form.querySelectorAll('input[name="paid"]').forEach((r) => { const off = of('kind') === 'people' && r.value !== 'all'; r.closest('label').hidden = off; if (off && r.checked) form.querySelector('input[name="paid"][value="all"]').checked = true; });
            form.querySelectorAll('[data-paid]').forEach((b) => { b.hidden = ! b.dataset.paid.split(' ').includes(of('paid')); });
            const total = form.querySelector('[data-total]'); if (! total) return;
            const sum = [...form.querySelectorAll('[data-sum]')].reduce((s, i) => s + num(i.value), 0);
            total.hidden = sum === 0; total.textContent = '{{ __('event_costs.total') }} ৳' + sum.toLocaleString('{{ app()->getLocale() === 'en' ? 'en-IN' : 'bn-BD' }}');
            const amount = form.querySelector('[data-amount]'); if (of('kind') === 'bazar' && sum > 0) amount.hidden = true; };
        form.addEventListener('change', fit); form.addEventListener('input', fit); fit(); })();
</script>
