{{-- M81.06 The next button of a job in the provider's list. Needs $booking (with this business, going on). Added by hand (batch 23). --}}
@php use App\Modules\ServiceJobs\Support\Jobs; @endphp
@allowed('commerce.service.job.work')
    @if (Jobs::mayDepart($booking))
        <form method="POST" action="{{ route('panel.service_work.depart', $booking->number) }}">@csrf<button type="submit" class="btn-primary h-12">{{ __('service_job.panel.depart') }}</button></form>
    @elseif (in_array($booking->state, ['on_the_way', 'started'], true))
        <a href="{{ route('panel.service_bookings.show', $booking->number) }}#job" class="btn-primary h-12">{{ __('service_job.panel.next.'.$booking->state) }}</a>
    @endif
@endallowed
