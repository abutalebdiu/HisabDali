{{-- M47.02 A text to copy into a mail; without javascript it can be marked and copied by hand. Needs $text, $id, $label. Added by hand (batch 29). --}}
<label for="{{ $id }}" class="sr-only">{{ $label }}</label>
<textarea id="{{ $id }}" class="input text-sm" rows="8" readonly>{{ $text }}</textarea>
<button type="button" class="btn-secondary mt-2" data-copy="{{ $id }}" data-copied="{{ __('free_invoices.one.copied') }}" hidden>{{ __('free_invoices.one.copy_text') }}</button>
@once
    <script>
        document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-copy]').forEach(button => { if (! navigator.clipboard) return; button.hidden = false;
            button.addEventListener('click', () => { const box = document.getElementById(button.dataset.copy); navigator.clipboard.writeText(box.value).then(() => { button.textContent = button.dataset.copied; }).catch(() => box.select()); }); }));
    </script>
@endonce
