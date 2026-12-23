{{-- M81.12 What an admin can do with a mark: take it away, or answer an objection with "it stays". Needs $mark. Added by hand (batch 24). --}}
@php use App\Modules\ServiceRatings\Support\RatingRules; $limits = [((array) RatingRules::get('note'))[0], 300]; @endphp
@if ($mark->state !== 'taken')
    @include('service_ratings::partials.note_form', ['form' => 't'.$mark->getKey(), 'action' => route('admin.service_ratings.mark_take', $mark->getKey()), 'title' => __('service_rating.admin.take'), 'button' => __('service_rating.admin.take'), 'help' => __('service_rating.admin.take_help'), 'limits' => $limits, 'tone' => 'primary'])
@endif
@if ($mark->stateKey() === 'asked')
    @include('service_ratings::partials.note_form', ['form' => 'k'.$mark->getKey(), 'action' => route('admin.service_ratings.mark_keep', $mark->getKey()), 'title' => __('service_rating.admin.keep_mark'), 'button' => __('service_rating.admin.keep_mark'), 'help' => __('service_rating.admin.both_read'), 'limits' => $limits])
@endif
