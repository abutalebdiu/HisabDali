{{--
    M34.03 What the catalog says about the chosen type, under the form: its
    note, a word about the number, and a suggested end date (start date plus
    the usual months) that the person can change. Without JavaScript the
    form works the same, only without the suggestion.

    hints: DocumentTypes::hints(...);  fixed: the type when the form has no
    type box (renew). Added by hand (batch 11).
--}}
<div data-type-hints class="text-sm text-gray-600 space-y-1" aria-live="polite">
    <p data-hint-note hidden></p>
    <p data-hint-number hidden>{{ __('documents.expiry.asks_number') }}</p>
    <p data-hint-date class="text-amber-800" hidden></p>
</div>
<script>
    (function () {
        var hints = @js($hints), fixed = @js($fixed ?? null);
        var box = document.currentScript.previousElementSibling;
        var form = box.closest('form');
        var kind = form.elements['kind'], from = form.elements['taken_on'], end = form.elements['expires_on'], number = form.elements['number'];
        var words = @js(__('documents.expiry.suggested')), bangla = @js(app()->getLocale() === 'bn');
        var suggested = '', own = false;

        function show(name, text) {
            var el = box.querySelector('[data-hint-' + name + ']');
            if (typeof text === 'string') el.textContent = text;
            el.hidden = !text;
        }
        function lastDay(start, months) {
            var p = start.split('-').map(Number);
            var total = p[0] * 12 + (p[1] - 1) + months, y = Math.floor(total / 12), m = total % 12;
            var day = Math.min(p[2], new Date(Date.UTC(y, m + 1, 0)).getUTCDate());
            return new Date(Date.UTC(y, m, day - 1)).toISOString().slice(0, 10);
        }
        function update(suggest) {
            var hint = hints[fixed || (kind ? kind.value : '')];
            show('note', hint ? hint.note : '');
            show('number', !!(hint && hint.number && number && number.value.trim() === ''));

            // Filled only after the start date or the type was changed here, and never over a date the person typed or cleared.
            if (!suggest || own) return show('date', '');
            var free = end && (end.value === '' || end.value === suggested);
            if (free && hint && hint.expiry && hint.months && from && /^\d{4}-\d{2}-\d{2}$/.test(from.value)) {
                suggested = lastDay(from.value, hint.months);
                end.value = suggested;
                var months = String(hint.months);
                show('date', words.replace(':months', bangla ? months.replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }) : months));
            } else if (free && suggested !== '') {
                end.value = suggested = '';
                show('date', '');
            } else {
                show('date', '');
            }
        }
        [kind, from].forEach(function (el) { if (el) el.addEventListener('change', function () { update(true); }); });
        if (number) number.addEventListener('change', function () { show('number', number.value.trim() === '' && (hints[fixed || (kind ? kind.value : '')] || {}).number === true); });
        if (end) end.addEventListener('change', function () { own = true; show('date', ''); });
        update(false);
    })();
</script>
