{{-- M27.01 Pictures of a sick plant (/panel/crop_photos/create). Needs $plants, $chosen, $noAi (reason or null), $sample, $formKey. Added by hand (batch 25). --}}
@php use App\Modules\CropPhotos\Models\CropPhoto; use App\Modules\FarmCases\Support\CaseSettings; use App\Support\Display; $most = (int) CaseSettings::get('look_photos'); @endphp
<x-layouts.panel :title="__('crop_photos.new')">
    <a href="{{ route('panel.crop_photos.index') }}" class="btn-link !px-0">← {{ __('crop_photos.title') }}</a>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('crop_photos.new') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('crop_photos.intro') }}</p>
    @include('crop_photos::partials.no_ai', ['why' => $noAi])
    <form method="POST" action="{{ route('panel.crop_photos.store') }}" enctype="multipart/form-data" class="card max-w-2xl space-y-5" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        <details class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900" open>
            <summary class="cursor-pointer font-medium">{{ __('crop_photos.guide_title') }}</summary>
            <ul class="mt-2 list-disc space-y-1 pl-5">@foreach (__('crop_photos.guide') as $line)<li>{{ $line }}</li>@endforeach</ul>
        </details>
        @include('crop_photos::partials.pictures', ['most' => $most, 'required' => true])
        @include('crop_photos::partials.plant')
        <fieldset>
            <legend class="label">{{ __('crop_photos.fields.plant_part') }}</legend>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                @foreach (CropPhoto::PARTS as $part)
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-gray-200 p-3 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50">
                        <input type="radio" name="plant_part" value="{{ $part }}" @checked(old('plant_part', 'leaf') === $part)> <span>{{ __('crop_photos.parts.'.$part) }}</span>
                    </label>
                @endforeach
            </div>
            @error('plant_part')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
        <x-form.number name="began_days" :label="__('crop_photos.fields.began_days')" :help="__('crop_photos.began_help')" :decimals="0" />
        <x-form.textarea name="words" :label="__('crop_photos.fields.words')" :help="__('crop_photos.words_help')" :maxlength="(int) CaseSettings::get('words_max')" />
        @if ($noAi === null)
            @include('ai_credits::partials.buy_hint', ['feature' => 'crop_photo'])
            @include('crop_photos::partials.notice')
            <div class="flex flex-wrap gap-2">
                <button type="submit" name="ask" value="1" class="btn-primary">{{ __('crop_photos.look') }}</button>
                <button type="submit" name="ask" value="0" class="btn-secondary">{{ __('crop_photos.without_ai') }}</button>
            </div>
            <p class="help">{{ __('crop_photos.never_sure') }}</p>
        @else
            <button type="submit" name="ask" value="0" class="btn-primary">{{ __('crop_photos.keep') }}</button>
        @endif
        <p class="help">{{ __('crop_photos.kept', ['days' => Display::number((int) CaseSettings::get('photo_keep_days'))]) }}</p>
    </form>
</x-layouts.panel>
