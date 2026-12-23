{{-- The picture box of both forms. Added by hand (batch 23). --}}
<label for="photo">{{ __('qr_messages.public.photo') }}</label>
<input type="file" id="photo" name="photo" accept="{{ collect((array) App\Modules\QrMessages\Support\QrMessageSettings::get('photo_mimes'))->map(fn ($m) => '.'.$m)->join(',') }}">
<p class="note">{{ __('qr_messages.public.photo_help') }}</p>
@error('photo')<p class="err">{{ $message }}</p>@enderror
