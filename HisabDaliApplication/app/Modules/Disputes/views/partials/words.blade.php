{{-- M20.02 The words and the pictures of a dispute's forms. Needs $id (a different one for each form on a page); $label if another, $photos = false for none. Added by hand (batch 16). --}}
@php $pictures = App\Modules\Complaints\Support\ComplaintSettings::class; [$least, $most] = (array) App\Modules\Disputes\Support\DisputeSettings::get('body'); @endphp
<x-form.textarea name="body" :id="'body_'.$id" :label="$label ?? __('dispute.fields.body')" :minlength="$least" :maxlength="$most" required />
@if ($photos ?? true)
    <div>
        <label for="photos_{{ $id }}" class="label">{{ __('dispute.fields.photos') }}</label>
        <input type="file" id="photos_{{ $id }}" name="photos[]" multiple accept="{{ collect((array) $pictures::get('photo_mimes'))->map(fn ($m) => '.'.$m)->join(',') }}" class="block w-full text-sm">
        <p class="help">{{ __('dispute.photos_help') }}</p>
        @foreach (['photos', 'photos.0', 'photos.1', 'photos.2'] as $key)@error($key)<p class="error">{{ $message }}</p>@enderror @endforeach
    </div>
@endif
