{{-- M49.02 Words to copy; without javascript they can be marked by hand. Needs $text, $id. Added by hand (batch 30). --}}
<label for="{{ $id }}" class="label">{{ __('coop_savings.dues.copy_label') }}</label>
<textarea id="{{ $id }}" class="input text-sm" rows="3" readonly>{{ $text }}</textarea>
<button type="button" class="btn-secondary mt-2" data-copy="{{ $id }}" data-copied="{{ __('coop_savings.buttons.copied') }}" hidden>{{ __('coop_savings.buttons.copy') }}</button>
@once
    <script>
        document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-copy]').forEach(button => { if (! navigator.clipboard) return; button.hidden = false;
            button.addEventListener('click', () => { const box = document.getElementById(button.dataset.copy); navigator.clipboard.writeText(box.value).then(() => { button.textContent = button.dataset.copied; }).catch(() => box.select()); }); }));
    </script>
@endonce
