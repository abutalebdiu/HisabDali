{{-- M80.17 An ad that begins with its pictures (/ads/post). Only for somebody who could use the AI on the next page. Added by hand (batch 48). --}}
@php use App\Modules\AdWriter\Support\AdPayers; use App\Modules\AdWriter\Support\AdWriterSettings; $me = auth()->user(); @endphp
@if (AdWriterSettings::offered($me, AdWriterSettings::WRITER) && AdPayers::choices($me, AdWriterSettings::WRITER) !== [])
    <form method="POST" action="{{ route('ads.photo_start') }}" enctype="multipart/form-data" class="mt-6 rounded-2xl border border-violet-200 bg-violet-50 p-5 shadow-sm">
        @csrf
        <label for="start_photos" class="block font-semibold text-violet-950">{{ __('ad_writer.start.title') }}</label>
        <p class="mt-1 text-sm text-violet-900">{{ __('ad_writer.start.text') }}</p>
        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
            <input id="start_photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="input h-12 min-w-0 flex-1 py-2.5 text-sm">
            <button type="submit" class="btn-primary h-12 justify-center !bg-violet-700 hover:!bg-violet-800">{{ __('ad_writer.start.button') }}</button>
        </div>
        @foreach ($errors->get('photos') as $message)<p class="error">{{ $message }}</p>@endforeach
    </form>
@endif
