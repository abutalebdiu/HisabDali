{{-- M71.02 Cubic feet beside the measures while they are typed; the server reckons it again (WoodMeasure). A row: [data-wood-row] with inputs [data-m=length|girth|width|thick|pieces] and [data-wood-cft]; the sum of a form in [data-wood-total]. Added by hand (batch 42). --}}
@once
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const digits = (s) => String(s || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)), bn = {{ \Illuminate\Support\Js::from(app()->getLocale() !== 'en') }};
        const show = (n) => { const t = n.toFixed(3).replace(/\.?0+$/, ''); return bn ? t.replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : t; };
        const one = (t) => { const m = /^(?:(\d+(?:\.\d+)?)\s+)?(\d+)\/(\d+)$/.exec(t); return m ? Number(m[1] || 0) + Number(m[2]) / Number(m[3]) : (/^\d+(\.\d+)?$/.test(t) ? Number(t) : NaN); };
        const inch = (v, feet) => { const t = digits(v).toLowerCase().replace(/\s*(ফুট|ফিট|feet|foot|ft\.?)\s*/g, "' ").replace(/\s*(ইঞ্চি|ইঞ্চ|inches|inch|in\.?)\s*/g, '" ').replace(/[’′]/g, "'").replace(/[”″]/g, '"').trim(); if (t === '') return NaN;
            const m = /^(?:([^'"]+)')?\s*(?:([^'"]+)"?)?$/.exec(t); if (! m) return NaN; if (! m[1] && ! t.includes('"')) return one(t) * (feet ? 12 : 1); return (m[1] ? one(m[1].trim()) * 12 : 0) + (m[2] ? one(m[2].trim()) : 0); };
        const row = (r) => { const get = (k) => r.querySelector('[data-m=' + k + ']'), v = (k, f) => get(k) ? inch(get(k).value, f) : NaN, l = v('length', true), g = v('girth'), w = v('width'), t = v('thick'), p = get('pieces') && get('pieces').value.trim() !== '' ? Number(digits(get('pieces').value)) : 1;
            const c = l * p * (g > 0 ? g * g / 27648 : w * t / 1728), out = r.querySelector('[data-wood-cft]'); if (out) out.textContent = c > 0 ? show(c) : ''; return [c > 0 ? Math.round(c * 1000) / 1000 : 0, c > 0 ? p : 0]; };
        document.querySelectorAll('[data-wood-row]').forEach((r) => r.addEventListener('input', () => { row(r); const f = r.closest('form'), total = f && f.querySelector('[data-wood-total]'); if (! total) return; const all = [...f.querySelectorAll('[data-wood-row]')].map(row); total.textContent = show(all.reduce((s, x) => s + x[0], 0)); }));
    });
</script>
@endonce
