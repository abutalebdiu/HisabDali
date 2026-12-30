{{--
    A box beside a list of people: type a whole mobile number or its last
    digits (English or Bangla) and pick the person in the list. The list
    itself holds only the last digits (batch 51), so the server is asked
    (panel.parties.find); offline the last four digits in the list decide.
    Shown only with javascript; without it the list alone does.
    Needs $for = the name of the select. Added by hand (batch 51).
--}}
@if (\App\Support\Access\Access::allowsAny(\App\Modules\Parties\Controllers\PartyFindController::KEYS))
    <div class="mt-2" data-find-mobile="{{ $for }}" hidden>
        <label for="find_mobile_{{ $for }}" class="text-xs text-gray-600">{{ __('parties.find.label') }}</label>
        <input type="text" id="find_mobile_{{ $for }}" inputmode="tel" autocomplete="off" maxlength="20" class="input" placeholder="{{ __('parties.find.placeholder') }}">
        <div class="mt-1 flex flex-wrap gap-2 text-sm" aria-live="polite" data-found></div>
    </div>
    @once
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const url = @js(route('panel.parties.find')), least = {{ (int) \App\Modules\Parties\Support\PartiesSettings::get('find_min_digits') }};
                const words = { none: @js(__('parties.find.none')), like: @js(__('parties.find.like')) };
                const digits = (v) => String(v ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/\D/g, '');
                document.querySelectorAll('[data-find-mobile]').forEach((box) => {
                    const select = document.querySelector(`select[name="${box.dataset.findMobile}"]`), input = box.querySelector('input'), out = box.querySelector('[data-found]');
                    if (!select) return;
                    box.hidden = false;
                    let timer = null, turn = 0;
                    const pick = (id) => { select.value = id; out.textContent = ''; input.value = ''; select.dispatchEvent(new Event('change', { bubbles: true })); };
                    const show = (ids, word) => {
                        out.textContent = '';
                        const options = [...select.options].filter((o) => o.value && ids.includes(o.value));
                        const note = options.length === 0 ? words.none : word;
                        if (note) { const p = document.createElement('p'); p.className = 'w-full text-gray-600'; p.textContent = note; out.appendChild(p); }
                        options.slice(0, 8).forEach((o) => {
                            const b = document.createElement('button');
                            b.type = 'button'; b.className = 'btn-secondary'; b.textContent = o.textContent.trim();
                            b.addEventListener('click', () => pick(o.value));
                            out.appendChild(b);
                        });
                    };
                    // No connection: people whose last four digits are the same, said so.
                    const local = (n) => show([...select.options].filter((o) => { const m = digits((o.textContent.match(/…([0-9০-৯]{4})/) || [])[1]); return m && m.endsWith(n.slice(-4)); }).map((o) => o.value), words.like);
                    const look = async () => {
                        const n = digits(input.value), mine = ++turn;
                        if (n.length < least || (/^01/.test(n) && n.length > 4 && n.length < 11)) { out.textContent = ''; return; } // too short, or a whole number that is only half typed
                        try {
                            const r = await fetch(url + '?mobile=' + encodeURIComponent(n), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                            if (!r.ok) throw new Error('no answer');
                            const found = (await r.json()).parties.map((p) => p.id);
                            if (mine === turn) show(found, '');
                        } catch (e) { if (mine === turn) local(n); }
                    };
                    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(look, 400); });
                    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); look(); } });
                });
            });
        </script>
    @endonce
@endif
