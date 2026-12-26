{{--
    M63.01 With serials::partials.numbers on a form: shows the field only for goods that have a number and offers those in stock. Needs $serials
    (Serials\Support\PageSale::choices). A line is an element with data-line that holds a select with data-item; a form for one good that is
    chosen already gives $serialItem, its id. Written by hand (batch 38).
--}}
@include('serials::partials.js')
<script>
    (() => {
        const serials = @js((object) $serials);
        const only = @js($serialItem ?? null);
        const refresh = (box) => {
            const field = box.querySelector('[data-serials]');
            const id = only ?? box.closest('[data-line]')?.querySelector('[data-item]')?.value;
            const info = serials[id];
            box.hidden = !info;
            let pick = box.querySelector('[data-serial-pick]');
            if (box.dataset.item !== (id ?? '')) { pick?.remove(); pick = null; box.dataset.item = id ?? ''; }
            if (info && !pick) field.after(window.HisabSerials.chooser(field, info.list));
        };
        const all = () => document.querySelectorAll('[data-serial-box]').forEach(refresh);
        document.addEventListener('change', (e) => {
            if (!e.target.matches('[data-item]')) return;
            const box = e.target.closest('[data-line]')?.querySelector('[data-serial-box]');
            if (!box) return;
            box.querySelector('[data-serials]').value = '';
            refresh(box);
        });
        // A new line is a copy of the last one: its list belongs to nobody yet.
        document.addEventListener('click', (e) => { if (e.target.closest('[data-add-line]')) setTimeout(() => { document.querySelectorAll('[data-serial-box]').forEach((b) => { const id = b.closest('[data-line]')?.querySelector('[data-item]')?.value ?? ''; if (b.dataset.item !== id || !id) { b.querySelector('[data-serial-pick]')?.remove(); b.dataset.item = '-'; } }); all(); }, 0); });
        all();
    })();
</script>
