{{-- M69.05 Which stays are ticked says what the agent should send, and how much what came differs; the page works without it. Added by hand (batch 41). --}}
<script>
(() => {
    const form = document.querySelector('[data-agent-settle]');
    if (!form) return;
    const bn = document.documentElement.lang !== 'en';
    const show = (p) => { const s = '৳' + (Math.abs(p) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); return (p < 0 ? '−' : '') + (bn ? s.replace(/[0-9]/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : s); };
    const typed = (name) => { const box = form.querySelector('[name="' + name + '"]'); const n = parseFloat(String(box ? box.value : '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/,/g, '')); return isNaN(n) ? null : Math.round(n * 100); };
    const put = (key, sum, on) => { form.querySelector('[data-line="' + key + '"]').hidden = !on; form.querySelector('[data-sum="' + key + '"]').textContent = show(sum); };
    const run = () => {
        let due = 0, commission = 0;
        form.querySelectorAll('[name="stays[]"]:checked').forEach((b) => { due += +b.dataset.due; commission += +b.dataset.commission; });
        due = Math.max(0, due); commission = Math.max(0, commission);
        const off = Math.min(due, commission), got = typed('got'), gave = typed('gave');
        put('off', off, off > 0); put('get', due - off, due - off > 0); put('give', commission - off, commission - off > 0);
        put('diff', got !== null ? got - (due - off) : (gave ?? 0) - (commission - off), got !== null || gave !== null);
    };
    form.addEventListener('input', run); run();
})();
</script>
