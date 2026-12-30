{{-- M80.18 Words, and pictures when $photos is not false. Needs $id, $label. Added by hand (batch 48). --}}
<x-form.textarea name="words" :id="'words_'.$id" :label="$label" maxlength="1000" rows="3" required />
@if ($photos ?? true)@include('safe_deals::partials.photos_field')@endif
