{{--
    Tick all on the page, how many are ticked, and buttons that wait for a
    tick. Without JavaScript the boxes and buttons still work. Needs: $form
    (its id), $field (name of the boxes). Added by hand (batch 12).
--}}
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const form = document.getElementById(@json($form));
        if (! form) return;
        const boxes = [...form.elements].filter((el) => el.type === 'checkbox' && el.name === @json($field));
        const all = form.querySelector('[data-bulk-all]');
        const count = form.querySelector('[data-bulk-count]');
        const digits = (n) => @json(app()->getLocale() === 'bn') ? String(n).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : String(n);
        const show = () => {
            const n = boxes.filter((box) => box.checked).length;
            all.checked = n > 0 && n === boxes.length;
            all.indeterminate = n > 0 && n < boxes.length;
            count.hidden = n === 0;
            count.textContent = @json(__('listing_bulk.ticked')).replace(':n', digits(n));
            form.querySelectorAll('[data-bulk-button]').forEach((button) => { button.disabled = n === 0; });
        };
        all.disabled = boxes.length === 0;
        all.addEventListener('change', () => { boxes.forEach((box) => { box.checked = all.checked; }); show(); });
        boxes.forEach((box) => box.addEventListener('change', show));
        show();
    });
</script>
