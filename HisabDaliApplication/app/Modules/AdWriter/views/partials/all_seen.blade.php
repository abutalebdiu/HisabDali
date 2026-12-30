{{-- M80.17 One tick for everything the AI filled, at the end of the form, and the little script that ticks a field when it is changed. Needs $aiOpen. Added by hand (batch 48). --}}
@if ($aiOpen !== [])
    <label class="flex items-start gap-2 rounded-2xl border border-violet-200 bg-violet-50 p-4 text-sm text-violet-950">
        <input type="checkbox" name="ai_seen[]" value="all" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-violet-700">
        <span><span class="font-medium">{{ __('ad_writer.all_seen') }}</span><span class="block text-violet-900">{{ __('ad_writer.all_seen_help') }}</span></span>
    </label>
    <script>
        document.querySelectorAll('[data-ai-field]').forEach((box) => box.addEventListener('input', (e) => {
            const tick = box.querySelector('[data-ai-mark] input');
            if (tick && e.target !== tick) tick.checked = true;
        }));
    </script>
@endif
