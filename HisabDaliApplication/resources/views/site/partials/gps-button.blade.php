{{--
    Optional GPS (M03.08, M03.10): the browser asks for permission only when
    the button is tapped, never on page load. Fills hidden lat and lng; the
    district and upazila stay what the person chose (FR-M03.08-04).
--}}
<div class="rounded-xl border border-gray-200 bg-gray-50 p-3 text-sm" data-gps>
    <input type="hidden" name="lat" value="{{ old('lat') }}" data-gps-lat>
    <input type="hidden" name="lng" value="{{ old('lng') }}" data-gps-lng>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" class="btn-secondary h-10 rounded-lg px-3 text-sm" data-gps-take>@include('site.partials.icon', ['name' => 'pin', 'class' => 'mr-1 h-4 w-4']) {{ __('location.gps_button') }}</button>
        <span class="text-emerald-800" data-gps-status @if (! old('lat')) hidden @endif>✓ {{ __('location.gps_saved') }}</span>
        <button type="button" class="text-sm text-gray-600 underline" data-gps-clear @if (! old('lat')) hidden @endif>{{ __('location.gps_clear') }}</button>
    </div>
    <p class="help mt-2">{{ __('location.gps_help') }}</p>
    @error('lat')<p class="error">{{ $message }}</p>@enderror
</div>
<script>
    (() => {
        const box = document.currentScript.previousElementSibling;
        const lat = box.querySelector('[data-gps-lat]'), lng = box.querySelector('[data-gps-lng]');
        const status = box.querySelector('[data-gps-status]'), clear = box.querySelector('[data-gps-clear]');
        const show = (text, ok) => { status.hidden = false; status.textContent = (ok ? '✓ ' : '') + text; clear.hidden = !ok; };
        box.querySelector('[data-gps-take]').addEventListener('click', () => {
            if (!navigator.geolocation) { show(@js(__('location.gps_failed')), false); return; }
            navigator.geolocation.getCurrentPosition((p) => {
                lat.value = p.coords.latitude.toFixed(6); lng.value = p.coords.longitude.toFixed(6);
                show(@js(__('location.gps_saved')), true);
            }, () => show(@js(__('location.gps_failed')), false), { timeout: 20000 });
        });
        clear.addEventListener('click', () => { lat.value = ''; lng.value = ''; status.hidden = true; clear.hidden = true; });
    })();
</script>
