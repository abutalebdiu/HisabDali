{{-- M36.03 "ছবি থেকে এন্ট্রি": a photo of a receipt, memo or challan becomes a draft to check. Added by hand (batch 11).
     Camera or gallery, up to $maxPages pages of one paper; what the paper is; the tick that the picture goes to the AI
     service as it is. The browser makes the photo smaller first (saves data on a phone); without that script the server
     does it. The same photo again is refused once, with a box to go on. --}}
@use('App\Support\Display')
<x-layouts.panel :title="__('ai_photos.title')">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-xl font-semibold">{{ __('ai_photos.title') }}</h1>
        <a href="{{ route('panel.ai_drafts.create') }}" class="btn-link">{{ __('ai_photos.type_instead') }}</a>
    </div>

    @if (! $moduleOn)
        <p class="card text-gray-700">{{ __('ai_drafts.messages.module_off') }}</p>
    @elseif (! $photosOn)
        <p class="card text-gray-700">{{ __('ai_photos.messages.photo_off') }}</p>
    @elseif (! $consent)
        <div class="card text-gray-700 space-y-2">
            <p>{{ __('ai_drafts.messages.consent_required') }}</p>
            @if (Route::has('account.consents.index'))
                <a href="{{ route('account.consents.index') }}" class="btn-secondary">{{ __('ai_drafts.card.open_consents') }}</a>
            @endif
        </div>
    @elseif ($papers === [])
        <p class="card text-gray-700">{{ __('ai_drafts.messages.no_kinds') }}</p>
    @else
        @php $same = session('ai_photo_same'); @endphp
        @include('ai_credits::partials.buy_hint', ['feature' => 'photo_draft'])
        <form method="POST" action="{{ route('panel.ai_photos.store') }}" enctype="multipart/form-data" class="card space-y-5" data-photo-form data-side="{{ $keepSide }}">
            @csrf
            <input type="hidden" name="client_request_id" value="{{ $clientRequestId }}">

            <fieldset>
                <legend class="label">{{ __('ai_photos.fields.paper') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($papers as $p)
                        <label class="flex items-start gap-3 rounded-xl border border-gray-200 p-3 cursor-pointer has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="paper" value="{{ $p }}" @checked(old('paper', $papers[0]) === $p) class="mt-1">
                            <span><span class="block font-medium">{{ __('ai_photos.papers.'.$p) }}</span><span class="text-xs text-gray-600">{{ __('ai_photos.paper_help.'.$p) }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('paper')<p class="error">{{ $message }}</p>@enderror
            </fieldset>

            <div>
                <label for="photos" class="label">{{ __('ai_photos.fields.photos') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
                <input id="photos" type="file" name="photos[]" multiple accept="{{ $accept }}" required data-photos
                       @class(['input file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-1.5 file:text-emerald-700', 'input-error' => $errors->has('photos') || $errors->has('photos.*')])>
                <button type="button" class="btn-secondary mt-2 hidden" data-camera>{{ __('ai_photos.camera') }}</button>
                <p class="help">{{ __('ai_photos.photos_help', ['n' => Display::number($maxPages), 'mb' => Display::number($maxMb)]) }}</p>
                @error('photos')<p class="error">{{ $message }}</p>@enderror
                @foreach ($errors->get('photos.*') as $messages)
                    <p class="error">{{ $messages[0] }}</p>
                @endforeach
                <div class="mt-3 flex flex-wrap gap-2" data-preview></div>
            </div>

            @if ($same)
                <div class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                    <p>{{ $same['number'] ? __('ai_photos.same_entry', ['number' => $same['number']]) : __('ai_photos.same_draft') }}
                        @if ($same['url'])<a href="{{ $same['url'] }}" class="btn-link">{{ __('ai_photos.open_same') }}</a>@endif
                    </p>
                    <x-form.checkbox name="same_is_fine" :label="__('ai_photos.fields.same_is_fine')" />
                </div>
            @endif

            <div class="rounded-xl bg-gray-50 p-3 text-sm text-gray-700">
                <p>{{ __('ai_photos.notice') }}</p>
                <x-form.checkbox name="notice" :label="__('ai_photos.fields.notice')" />
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="btn-primary" data-send>{{ __('ai_photos.read') }}</button>
                @if ($remaining !== null)
                    <span class="text-sm text-gray-600">{{ __('ai_photos.remaining', ['n' => Display::number($remaining)]) }}</span>
                @endif
            </div>
            <p class="text-xs text-gray-500">{{ __('ai_drafts.card.confirm_note') }}</p>
        </form>

        <script>
            (() => {
                const form = document.querySelector('[data-photo-form]');
                const input = form.querySelector('[data-photos]');
                const preview = form.querySelector('[data-preview]');
                const camera = form.querySelector('[data-camera]');
                const send = form.querySelector('[data-send]');
                const side = Number(form.dataset.side) || 2000;
                let busy = false;

                // Smaller and upright before it leaves the phone; as it is when the browser cannot.
                const shrink = async (file) => {
                    try {
                        const img = await createImageBitmap(file, { imageOrientation: 'from-image' });
                        const scale = Math.min(1, side / Math.max(img.width, img.height));
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.max(1, Math.round(img.width * scale));
                        canvas.height = Math.max(1, Math.round(img.height * scale));
                        const g = canvas.getContext('2d');
                        g.fillStyle = 'white';
                        g.fillRect(0, 0, canvas.width, canvas.height);
                        g.drawImage(img, 0, 0, canvas.width, canvas.height);
                        const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.85));
                        return blob && blob.size < file.size ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : file;
                    } catch (e) {
                        return file;
                    }
                };

                const show = () => {
                    preview.replaceChildren(...[...input.files].map((file) => {
                        const img = document.createElement('img');
                        img.src = URL.createObjectURL(file);
                        img.alt = '';
                        img.className = 'h-28 rounded-lg border border-gray-200';
                        return img;
                    }));
                };

                input.addEventListener('change', async () => {
                    busy = true;
                    send.disabled = true;
                    const files = await Promise.all([...input.files].map(shrink));
                    try {
                        const list = new DataTransfer();
                        files.forEach((f) => list.items.add(f));
                        input.files = list.files;
                    } catch (e) { /* the photos go as they are */ }
                    busy = false;
                    send.disabled = false;
                    show();
                });

                if (matchMedia('(pointer: coarse)').matches) {
                    camera.classList.remove('hidden');
                    camera.addEventListener('click', () => {
                        input.setAttribute('capture', 'environment');
                        input.click();
                        input.removeAttribute('capture');
                    });
                }

                form.addEventListener('submit', (e) => {
                    if (busy) { e.preventDefault(); return; }
                    send.disabled = true;
                    send.textContent = @json(__('ai_photos.reading'));
                });
            })();
        </script>
    @endif
</x-layouts.panel>
