{{--
    M25.03 online duplicate guard (FR-M25.03-06/07). Hand-written partial: put it inside any money or stock
    form whose route uses the "idempotent" middleware. The key stays the same when the form comes back with
    errors (old()), so a double tap or a resend after a slow answer is saved only once; the submit buttons
    are turned off after the first press.
--}}
<input type="hidden" name="_idempotency_key" value="{{ old('_idempotency_key', (string) \Illuminate\Support\Str::uuid7()) }}">
@once
    <script>
        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!form.querySelector('input[name="_idempotency_key"]') || e.defaultPrevented) return;
            setTimeout(function () {
                form.querySelectorAll('button[type=submit], input[type=submit]').forEach(function (b) {
                    b.disabled = true;
                    b.setAttribute('aria-busy', 'true');
                });
            }, 0);
        }, true);
    </script>
@endonce
