{{-- M80.17 The title or the text of the AI beside the person's own, which stays. Needs $field (title or description), $aiOffers. Added by hand (batch 48). --}}
@if (isset($aiOffers[$field]))
    <div class="mt-2 rounded-lg bg-violet-50 px-3 py-2 text-sm text-violet-900">
        <p class="font-medium">{{ __('ad_writer.offer') }}</p>
        <p class="mt-1 whitespace-pre-line break-words">{{ $aiOffers[$field] }}</p>
        <button type="submit" name="do" value="ai_{{ $field }}" class="btn-secondary mt-2">{{ __('ad_writer.take') }}</button>
    </div>
@endif
