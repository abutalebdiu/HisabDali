{{-- M80.15 How to hear of new ads. Needs $id (a different one for each form of a page), $how, $sms, $smsOffered. Added by hand (batch 24). --}}
@php use App\Modules\AdSearches\Models\AdSearch; use App\Modules\Classifieds\Support\AdSettings; use App\Support\Display; @endphp
<fieldset>
    <legend class="label">{{ __('ad_search.fields.how') }}</legend>
    <div class="mt-1 grid gap-2 sm:grid-cols-2">
        @foreach (AdSearch::HOW as $key)
            <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm has-[:checked]:border-violet-500 has-[:checked]:bg-violet-50">
                <input type="radio" id="{{ $id }}_{{ $key }}" name="how" value="{{ $key }}" class="h-4 w-4 accent-violet-600" @checked($how === $key) required>
                <span>{{ __('ad_search.how.'.$key, ['hour' => Display::digits(sprintf('%02d:00', (int) AdSettings::get('search_hour')))]) }}</span>
            </label>
        @endforeach
    </div>
    @error('how')<p class="error">{{ $message }}</p>@enderror
</fieldset>
@if ($smsOffered)
    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="with_sms" value="1" @checked($sms) class="mt-0.5 h-4 w-4 rounded border-gray-300 text-violet-600"> <span>{{ __('ad_search.fields.with_sms') }}<span class="help block">{{ __('ad_search.sms_help', ['count' => Display::number((int) AdSettings::get('search_sms_day'))]) }}</span></span></label>
@endif
