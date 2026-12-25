{{-- M54.02 The two buttons beside a box of meals, and the sums under a sheet while it is changed. Pages work without it. $counts (kind => hundredths) when there are sums. Added by hand (batch 33). --}}
<script>
(() => {
    const bn = document.documentElement.lang === 'bn', digits = '০১২৩৪৫৬৭৮৯', most = {{ intdiv((int) \App\Modules\Mess\Support\MessSettings::get('meals_max'), 100) }}, counts = @json($counts ?? []);
    const read = (v) => { v = String(v).replace(/[০-৯]/g, (d) => digits.indexOf(d)).trim(); const half = v.includes('½'); return (parseFloat(v.replace('½', '')) || 0) + (half ? 0.5 : 0); };
    const say = (n) => { const whole = Math.floor(n), rest = n - whole; let s = rest === 0.5 ? (whole || '') + '½' : String(Math.round(n * 100) / 100); return bn ? s.replace(/[0-9]/g, (d) => digits[d]) : s; };
    const sums = () => {
        const all = {}; let units = 0;
        document.querySelectorAll('[data-step]').forEach((b) => { const k = b.dataset.step; if (!k) return; const n = read(b.querySelector('input').value); all[k] = (all[k] || 0) + n; units += n * (counts[k.replace('guest_', '')] || 0) / 100; });
        document.querySelectorAll('[data-sum]').forEach((s) => { const k = s.dataset.sum; s.textContent = say(k === 'units' ? units : all[k] || 0); });
    };
    document.querySelectorAll('[data-step]').forEach((box) => {
        const input = box.querySelector('input');
        if (input.disabled) return;
        const move = (by) => { input.value = say(Math.max(0, Math.min(most, Math.round((read(input.value) + by) * 2) / 2))); input.dispatchEvent(new Event('input', { bubbles: true })); };
        box.querySelectorAll('button').forEach((b) => { b.classList.remove('hidden'); b.addEventListener('click', () => move(b.hasAttribute('data-more') ? 0.5 : -0.5)); });
        input.classList.add('!rounded-none');
        input.addEventListener('input', sums);
    });
})();
</script>
