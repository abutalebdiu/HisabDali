{{-- M81.12 Above the buyer's button to cancel, when it is late: it is counted, and what for. Needs $booking. Added by hand (batch 24). --}}
@if (\App\Modules\ServiceChanges\Support\Cancels::isLate($booking) && ! \App\Modules\ServiceRatings\Support\Ratings::isFree($booking))
    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('service_rating.marks.late_note', ['max' => App\Support\Display::number((int) \App\Modules\ServiceCatalog\Support\ServiceSettings::get('buyer_marks_max')), 'days' => App\Support\Display::number((int) \App\Modules\ServiceCatalog\Support\ServiceSettings::get('buyer_marks_days'))]) }}</p>
@endif
