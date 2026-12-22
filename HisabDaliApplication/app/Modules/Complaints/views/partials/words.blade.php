{{-- M20.01 The words and the pictures of a complaint's forms. Needs $id (a different one for each form on a page); $label if another. Added by hand (batch 15). --}}
@php $settings = App\Modules\Complaints\Support\ComplaintSettings::class; [$least, $most] = (array) $settings::get('body'); @endphp
<x-form.textarea name="body" :id="'body_'.$id" :label="$label ?? __('complaint.fields.body')" :minlength="$least" :maxlength="$most" required />
<div>
    <label for="photos_{{ $id }}" class="label">{{ __('complaint.fields.photos') }}</label>
    <input type="file" id="photos_{{ $id }}" name="photos[]" multiple accept="{{ collect((array) $settings::get('photo_mimes'))->map(fn ($m) => '.'.$m)->join(',') }}" class="block w-full text-sm">
    <p class="help">{{ __('complaint.photos_help') }}</p>
    @foreach (['photos', 'photos.0', 'photos.1', 'photos.2'] as $key)@error($key)<p class="error">{{ $message }}</p>@enderror @endforeach
</div>
