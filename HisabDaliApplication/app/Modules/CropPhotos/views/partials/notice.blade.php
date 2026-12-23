{{-- What happens to a picture that is shown to the AI, and the tick for it. Added by hand (batch 25). --}}
<div class="rounded-xl bg-gray-50 p-3 text-sm text-gray-700">
    <p>{{ __('crop_photos.notice') }}</p>
    <x-form.checkbox name="notice" :label="__('crop_photos.fields.notice')" />
</div>
