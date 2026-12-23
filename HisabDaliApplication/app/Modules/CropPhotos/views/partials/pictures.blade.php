{{--
    Field for pictures of a plant: camera or gallery. The browser makes them smaller and upright first, which saves data on a phone;
    without javascript they go as they are and the server does it. Needs $most, optional $label, $required, $help. Added by hand (batch 25).
--}}
@php
    use App\Modules\FarmCases\Support\CaseSettings;
    $accept = implode(',', array_unique(array_map(fn ($m) => 'image/'.($m === 'jpg' ? 'jpeg' : $m), (array) CaseSettings::get('photo_mimes'))));
    $wrong = $errors->has('photos') || $errors->has('photos.*');
@endphp
<div data-plant-pictures data-side="{{ (int) CaseSettings::get('photo_side') }}">
    <label for="photos" class="label">{{ $label ?? __('crop_photos.fields.photos') }}@if ($required ?? false) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
    <input id="photos" type="file" name="photos[]" multiple accept="{{ $accept }}" @required($required ?? false) @if ($wrong) aria-invalid="true" @endif
           @class(['input file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-1.5 file:text-emerald-700', 'input-error' => $wrong])>
    <p class="help">{{ $help ?? __('crop_photos.photos_help', ['count' => App\Support\Display::number($most)]) }}</p>
    @error('photos')<p class="error">{{ $message }}</p>@enderror
    @foreach ($errors->get('photos.*') as $messages)<p class="error">{{ $messages[0] }}</p>@endforeach
    <div class="mt-2 flex flex-wrap gap-2" data-preview></div>
</div>
@once
<script>
    document.querySelectorAll('[data-plant-pictures]').forEach((box) => {
        const input = box.querySelector('input[type=file]'), preview = box.querySelector('[data-preview]'), side = Number(box.dataset.side) || 1600;
        const buttons = input.form ? input.form.querySelectorAll('button[type=submit]') : [];
        const shrink = async (file) => {
            try {
                const img = await createImageBitmap(file, {imageOrientation: 'from-image'}), scale = Math.min(1, side / Math.max(img.width, img.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(img.width * scale));
                canvas.height = Math.max(1, Math.round(img.height * scale));
                canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
                const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.85));
                return blob && blob.size < file.size ? new File([blob], 'photo.jpg', {type: 'image/jpeg'}) : file;
            } catch (e) { return file; }
        };
        input.addEventListener('change', async () => {
            buttons.forEach((b) => { b.disabled = true; });
            try {
                const list = new DataTransfer();
                (await Promise.all([...input.files].map(shrink))).forEach((f) => list.items.add(f));
                input.files = list.files;
            } catch (e) { /* they go as they are */ }
            buttons.forEach((b) => { b.disabled = false; });
            preview.replaceChildren(...[...input.files].map((file) => {
                const img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                img.alt = '';
                img.className = 'h-24 rounded-lg border border-gray-200';
                return img;
            }));
        });
    });
</script>
@endonce
