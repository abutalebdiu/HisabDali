{{-- M56.02 Pictures to add. Added by hand (batch 34). --}}
@php use App\Modules\MyPapers\Support\Papers; use App\Support\Display; @endphp
<label for="pictures" class="label">{{ __('my_papers.fields.pictures') }}</label>
<input type="file" id="pictures" name="pictures[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="block w-full text-sm">
<p class="help">{{ __('my_papers.form.pictures', ['n' => Display::number((int) Papers::get('pictures'))]) }}</p>
@foreach (['pictures', 'pictures.*'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
