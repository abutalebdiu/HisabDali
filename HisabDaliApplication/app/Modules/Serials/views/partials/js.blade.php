{{-- M63.01 The small script behind the field for IMEI and serial numbers, for serials::partials.script and serials::partials.pos. A help on top: the field is a plain text box without it. Written by hand (batch 38). --}}
@once
    <script>
        window.HisabSerials = (() => {
            const words = @js(['pick' => __('serials.pick'), 'label' => __('serials.field'), 'help' => __('serials.field_help'), 'bn' => app()->getLocale() !== 'en']);
            const bnDigits = '০১২৩৪৫৬৭৮৯';
            const shown = (n) => words.bn ? String(n).replace(/\d/g, (d) => bnDigits[d]) : String(n);
            const clean = (s) => String(s ?? '').replace(/[০-৯]/g, (d) => bnDigits.indexOf(d)).replace(/[\s\-.\/_:#]+/g, '').toUpperCase();
            const split = (s) => String(s ?? '').split(/[\s,;،|]+/).map(clean).filter(Boolean);
            // One more number in the field, once.
            const put = (field, number) => {
                const all = split(field.value);
                if (all.includes(clean(number))) return false;
                field.value = [...all, clean(number)].join('\n');
                field.dispatchEvent(new Event('input', { bubbles: true }));
                return true;
            };
            const options = (select, list) => {
                select.innerHTML = '';
                select.appendChild(new Option(words.pick, ''));
                (list || []).forEach((n) => select.appendChild(new Option(n.join(' / '), n[0])));
                select.hidden = !list || list.length === 0;
            };
            const chooser = (field, list) => {
                const select = document.createElement('select');
                select.className = 'input mt-1'; select.setAttribute('aria-label', words.pick); select.dataset.serialPick = '';
                options(select, list);
                select.addEventListener('change', () => { if (select.value) put(field, select.value); select.value = ''; });
                return select;
            };
            // Enter of a scanner starts a new line and does not send the form: a text box does that by itself.

            // ---- the counter ------------------------------------------------
            const add = (line, info, row) => {
                if (!info.serials) return;
                const box = document.createElement('div'); box.className = 'col-span-12 grid gap-2 sm:grid-cols-2';
                const label = document.createElement('label'); label.className = 'text-xs text-gray-600'; label.textContent = words.label;
                const field = document.createElement('textarea'); field.className = 'input mt-1 font-mono'; field.rows = 1; field.dataset.name = 'numbers'; field.dataset.serials = ''; field.autocomplete = 'off'; field.spellcheck = false;
                field.value = row?.numbers ?? '';
                label.appendChild(field);
                box.append(label, chooser(field, info.serials.list));
                line.appendChild(box);
            };
            const find = (items, text) => {
                const n = clean(text);
                if (n.length < 4) return null;
                for (const id of Object.keys(items)) {
                    const piece = (items[id].serials?.list || []).find((p) => p.includes(n));
                    if (piece) return { id, number: piece[0] };
                }
                return null;
            };
            const scan = (box, piece, make) => {
                const line = [...box.querySelectorAll('[data-line]')].find((l) => l.dataset.item === piece.id) || make();
                const field = line?.querySelector('[data-serials]');
                if (!field) return;
                const before = split(field.value).length;
                if (!put(field, piece.number)) return;
                const qty = line.querySelector('[data-qty]');
                const now = parseFloat(String(qty.value).replace(/[০-৯]/g, (d) => bnDigits.indexOf(d))) || 0;
                if (before + 1 > now) { qty.value = shown(before + 1); qty.dispatchEvent(new Event('input', { bubbles: true })); }
            };

            return { clean, split, put, options, chooser, add, find, scan };
        })();
    </script>
@endonce
