{{--
    M81.12 Stars and ready words of one side, and the button; works without a script. Needs $side (buyer or provider), $rating (or null) and
    $button (words). The form around it carries the address. Added by hand (batch 24).
--}}
@php
    use App\Modules\ServiceRatings\Models\ServiceRating; use App\Modules\ServiceRatings\Support\RatingRules; use App\Support\Display;
    $typed = $errors->hasAny(['stars', 'words', 'words.*', 'body']); $now = (string) ($typed ? old('stars') : $rating?->stars); $ticked = (array) ($typed ? old('words', []) : $rating?->words);
    $words = ServiceRating::WORDS[$side]; $good = array_slice($words, 0, $side === ServiceRating::BUYER ? 5 : 4); $bad = array_slice($words, count($good));
@endphp
<fieldset>
    <legend class="label">{{ __('service_rating.fields.stars') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></legend>
    <div class="mt-1 flex flex-wrap gap-2">
        @foreach (range(1, 5) as $n)
            <label class="flex h-12 cursor-pointer items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 text-sm has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50">
                <input type="radio" name="stars" value="{{ $n }}" class="h-4 w-4 accent-amber-500" @checked($now === (string) $n) required>
                <span>{{ Display::number($n) }} <span aria-hidden="true" class="text-amber-500">★</span></span>
            </label>
        @endforeach
    </div>
    <p class="help">{{ __('service_rating.scale') }}</p>
    @error('stars')<p class="error">{{ $message }}</p>@enderror
</fieldset>
<fieldset>
    <legend class="label">{{ __('service_rating.fields.words') }}</legend>
    @foreach ([$good, $bad] as $row)
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach ($row as $word)
                <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm has-[:checked]:border-teal-600 has-[:checked]:bg-teal-50"><input type="checkbox" name="words[]" value="{{ $word }}" class="h-4 w-4 rounded border-gray-300 text-teal-600" @checked(in_array($word, $ticked, true))> {{ __('service_rating.words.'.$side.'.'.$word) }}</label>
            @endforeach
        </div>
    @endforeach
    @error('words.*')<p class="error">{{ $message }}</p>@enderror
</fieldset>
@if ($side === ServiceRating::BUYER)
    <x-form.textarea name="body" id="rating_body" :label="__('service_rating.fields.body')" :value="$rating?->body" :maxlength="(int) RatingRules::get('body')" :help="__('service_rating.body_help')" />
@endif
<button type="submit" class="{{ $side === ServiceRating::BUYER ? 'inline-flex h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700 sm:w-auto' : 'btn-primary' }}">{{ $button }}</button>
