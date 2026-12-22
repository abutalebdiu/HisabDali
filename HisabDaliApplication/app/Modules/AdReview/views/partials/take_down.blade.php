{{-- M80.07, M80.08 Take an ad off for good, with a reason of the list, own words, or both. Needs $action, $ladder, $step, $mayStep. Added by hand (batch 20). --}}
<form method="POST" action="{{ $action }}" class="card space-y-3" novalidate>
    @csrf
    <h2 class="font-semibold">{{ __('ad_review.form.down') }}</h2>
    <p class="help">{{ __('ad_review.form.down_help') }}</p>
    <x-form.select name="reason_key" :label="__('ad_review.form.reason')" :options="\App\Modules\AdReview\Models\AdRejectReason::options()" />
    <x-form.textarea name="reason" :label="__('ad_review.form.own_words')" maxlength="400" :help="__('ad_review.form.own_words_help')" />
    @include('ad_review::partials.ladder')
    <button type="submit" class="btn-secondary !text-red-700">{{ __('ad_review.form.down') }}</button>
</form>
