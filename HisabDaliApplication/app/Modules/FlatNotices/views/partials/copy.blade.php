{{-- M50.05 Words to copy; without javascript they can be marked by hand. Needs $text, $id, $rows. Added by hand (batch 31). --}}
<label for="{{ $id }}" class="label">{{ __('flat_notices.copy.label') }}</label>
<textarea id="{{ $id }}" class="input text-sm" rows="{{ $rows ?? 6 }}" readonly>{{ $text }}</textarea>
<button type="button" class="btn-secondary mt-2" data-copy="{{ $id }}" data-copied="{{ __('flat_notices.copy.done') }}" hidden>{{ __('flat_notices.copy.button') }}</button>
@once
    <script>
        document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-copy]').forEach(button => { if (! navigator.clipboard) return; button.hidden = false;
            button.addEventListener('click', () => { const box = document.getElementById(button.dataset.copy); navigator.clipboard.writeText(box.value).then(() => { button.textContent = button.dataset.copied; }).catch(() => box.select()); }); }));
    </script>
@endonce
