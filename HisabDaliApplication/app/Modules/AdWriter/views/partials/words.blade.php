{{-- M80.17 Words of the AI are still in this ad. Needs $ad; $for = own, admin or buyer (a buyer sees it only when the admin wants so). Added by hand (batch 48). --}}
@if ($ad->ai_words && ($for !== 'buyer' || App\Modules\Classifieds\Support\AdSettings::get('ai_shown')))
    <p class="mt-2 text-xs text-violet-800"><span class="rounded-full bg-violet-100 px-2 py-0.5">{{ __('ad_writer.words_of_ai.'.$for) }}</span></p>
@endif
