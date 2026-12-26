{{-- M64 Words to copy. Needs $title, $text; $copy and $copied. Added by hand (batch 38). --}}
<section class="card mt-4 max-w-2xl print:hidden" data-copy><label for="message" class="font-semibold">{{ $title }}</label>
    <textarea id="message" rows="5" readonly class="input mt-2 text-sm">{{ $text }}</textarea>
    <button type="button" class="btn-secondary mt-2 hidden" data-done="{{ __('site_credits.message.copied') }}">{{ __('site_credits.message.copy') }}</button></section>
<script>
    (() => {
        const box = document.querySelector('[data-copy]'), button = box?.querySelector('button');
        if (!button || !navigator.clipboard) return;
        button.classList.remove('hidden');
        button.addEventListener('click', () => navigator.clipboard.writeText(box.querySelector('textarea').value).then(() => { button.textContent = button.dataset.done; }));
    })();
</script>
