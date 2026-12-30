{{-- M80.17 Under a field the AI filled: read it, then change it or tick it. Needs $field (its name on the form), $ai. Added by hand (batch 48). --}}
@if (in_array($field, $aiOpen ?? [], true))
    <label class="mt-1 flex flex-wrap items-center gap-x-2 rounded-lg bg-violet-50 px-2 py-1.5 text-sm text-violet-900" data-ai-mark>
        <span class="font-medium">{{ __('ad_writer.check') }}</span>
        @if (in_array($field, (array) $ai?->unsure, true))<span class="text-amber-800">{{ __('ad_writer.unsure') }}</span>@endif
        <span class="inline-flex items-center gap-1.5"><input type="checkbox" name="ai_seen[]" value="{{ $field }}" class="h-4 w-4 rounded border-gray-300 text-violet-700"> {{ __('ad_writer.seen') }}</span>
    </label>
@endif
