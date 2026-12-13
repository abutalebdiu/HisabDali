{{--
    M22.01 Live length counter for the template form (Added by hand). Under each text it shows,
    with sample values in place of the {placeholders}: for SMS the encoding, characters and
    SMS parts (Bangla/Unicode 70, or 67 per part; English GSM 160, or 153 per part;
    BR-M22.01-01, -02), for in-app and push the characters against the limit; and the
    filled-in text. The server checks the same rules again (App\Modules\Templates\Support\SmsCounter).
--}}
@php
    use App\Modules\Templates\Models\NotificationTemplate;
    use App\Modules\Templates\Support\SmsCounter;

    $counterConfig = [
        'channel' => $channel,
        'gsm' => SmsCounter::GSM_BASIC,
        'ext' => SmsCounter::GSM_EXTENDED,
        'limits' => SmsCounter::LIMITS,
        'textLimits' => [
            'push' => (int) config('hisabdali.templates.push_max_chars', 120),
            'in_app' => (int) config('hisabdali.templates.in_app_max_chars', 500),
        ],
        'samples' => ['bn' => NotificationTemplate::samples('bn'), 'en' => NotificationTemplate::samples('en')],
        'bn' => app()->getLocale() === 'bn',
        'words' => [
            'counter' => __('templates.counter'),
            'over' => __('templates.counter_over'),
            'chars' => __('templates.counter_chars'),
            'enc' => __('templates.encoding'),
        ],
    ];
@endphp

<script>
(() => {
    const cfg = @json($counterConfig);
    const form = document.currentScript.closest('form');
    if (!form) return;

    const gsm = new Set(Array.from(cfg.gsm));
    const ext = new Set(Array.from(cfg.ext));
    const bnDigits = '০১২৩৪৫৬৭৮৯';
    const digits = (value) => cfg.bn ? String(value).replace(/[0-9]/g, (d) => bnDigits[d]) : String(value);
    const ascii = (value) => String(value).replace(/[০-৯]/g, (d) => bnDigits.indexOf(d));
    const words = (text, values) => text.replace(/:([a-z]+)/g, (m, k) => (k in values ? values[k] : m));
    const fill = (text, locale) => text.replace(/\{([a-z][a-z0-9_]*)\}/g, (m, name) => cfg.samples[locale][name] ?? m);

    const count = (text) => {
        let isGsm = true;
        let length = 0;
        for (const ch of text) {
            if (gsm.has(ch)) { length += 1; }
            else if (ext.has(ch)) { length += 2; }
            else { isGsm = false; break; }
        }
        const encoding = isGsm ? 'gsm7' : 'ucs2';
        // UCS-2 counts UTF-16 units, the same as a JavaScript string length.
        const chars = isGsm ? length : text.length;
        const limit = cfg.limits[encoding];
        const segments = chars === 0 ? 0 : (chars <= limit.single ? 1 : Math.ceil(chars / limit.part));
        return { encoding, chars, segments };
    };

    const channel = () => {
        const select = form.querySelector('select[name="channel"]');
        return select && !select.disabled && select.value ? select.value : cfg.channel;
    };

    const update = () => {
        const maxInput = form.querySelector('[name="max_segments"]');
        const max = parseInt(ascii(maxInput ? maxInput.value : ''), 10) || 0;

        for (const locale of ['bn', 'en']) {
            const area = form.querySelector('textarea[name="body_' + locale + '"]');
            const out = form.querySelector('[data-counter="' + locale + '"]');
            const preview = form.querySelector('[data-preview="' + locale + '"]');
            if (!area || !out) continue;

            if (area.value.trim() === '') {
                out.textContent = '';
                if (preview) preview.classList.add('hidden');
                continue;
            }

            const text = fill(area.value, locale);
            const ch = channel();
            let line;
            let over;

            if (ch === 'sms') {
                const c = count(text);
                line = words(cfg.words.counter, { encoding: cfg.words.enc[c.encoding], chars: digits(c.chars), segments: digits(c.segments) });
                over = max > 0 && c.segments > max;
                if (over) line += ' — ' + words(cfg.words.over, { max: digits(max) });
            } else {
                const limit = cfg.textLimits[ch] || 0;
                const n = Array.from(text).length;
                line = words(cfg.words.chars, { chars: digits(n), max: digits(limit) });
                over = n > limit;
            }

            out.textContent = line;
            out.classList.toggle('text-rose-700', over);
            out.classList.toggle('text-gray-500', !over);

            if (preview) {
                preview.textContent = text;
                preview.classList.remove('hidden');
            }
        }
    };

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
})();
</script>
