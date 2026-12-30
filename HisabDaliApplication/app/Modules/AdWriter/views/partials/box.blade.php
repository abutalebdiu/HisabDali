{{--
    M80.17 "ছবি দেখে লিখে দাও" at the top of the form of a draft (inside that form: its buttons keep what was written, like the others).
    Nothing while nobody could use it. Needs $ad, $photos, $ai (AdAiDraft or null), $aiOpen, $aiOffers. Added by hand (batch 48).
--}}
@php
    use App\Modules\AdWriter\Models\AdAiDraft; use App\Modules\AdWriter\Support\AdPayers; use App\Modules\AdWriter\Support\AdWriterSettings; use App\Modules\Privacy\Support\Consents; use App\Support\Display; use Illuminate\Support\Str;
    $me = auth()->user();
    $payers = AdWriterSettings::offered($me, AdWriterSettings::WRITER) ? AdPayers::choices($me, AdWriterSettings::WRITER) : [];
    $go = min(AdWriterSettings::photos(), max(1, $photos->count()));
@endphp
@if ($payers !== [] || $aiOpen !== [])
<section id="ai" class="scroll-mt-40 rounded-2xl border border-violet-200 bg-violet-50 p-4 text-sm text-violet-950 shadow-sm sm:p-5">
    <h2 class="text-base font-semibold">{{ __('ad_writer.title') }}</h2>
    @if ($ai?->state === AdAiDraft::PROPOSED)
        <p class="mt-1" role="status">{{ __('ad_writer.on_form') }}</p>
        <button type="submit" name="do" value="ai_drop" class="btn-secondary mt-2">{{ __('ad_writer.drop') }}</button>
    @elseif ($aiOpen !== [])
        <p class="mt-1" role="status">{{ __('ad_writer.still_open', ['count' => Display::number(count($aiOpen))]) }}</p>
    @endif
    @if ($aiOpen !== [] && AdWriterSettings::isSample())<p class="mt-1 text-xs">{{ __('ad_writer.sample') }}</p>@endif
    @error('ai')<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-amber-900" role="alert">{{ $message }}</p>@enderror
    @if ($payers !== [] && ! Consents::allowsAi($me))
        <p class="mt-1">{{ __('ad_writer.no_ai.consent') }} @if (Route::has('account.consents.index'))<a href="{{ route('account.consents.index') }}" class="font-medium underline">{{ __('ad_writer.to_consents') }}</a>@endif</p>
    @elseif ($payers !== [])
        <details class="mt-2" @if ($aiOpen === []) open @endif>
            <summary class="cursor-pointer font-medium">{{ __($aiOpen === [] ? 'ad_writer.how' : 'ad_writer.again') }}</summary>
            <p class="mt-1">{{ __('ad_writer.intro') }}</p>
            <input type="hidden" name="ai_key" value="{{ Str::uuid() }}">
            @if ($photos->isEmpty())
                <label for="ai_photo_files" class="label mt-3">{{ __('ad_writer.pick') }}</label>
                <input id="ai_photo_files" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="input h-12 w-full py-2.5 text-sm">
            @endif
            <div class="mt-3"><x-form.text name="ai_words" :label="__('ad_writer.words')" :help="__('ad_writer.words_help')" :maxlength="(int) AdWriterSettings::get('words_max')" class="h-12" autocomplete="off" /></div>
            @include('ad_writer::partials.payers', ['payers' => $payers])
            <p class="mt-3">{{ __('ad_writer.notice', ['count' => Display::number($go)]) }}</p>
            <button type="submit" name="do" value="ai_write" class="btn-primary mt-3 h-12 justify-center !bg-violet-700 px-6 hover:!bg-violet-800">{{ __('ad_writer.button') }}</button>
        </details>
    @endif
</section>
@endif
