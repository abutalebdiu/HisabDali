{{-- M68.04 The bill of a team when its work is done (/panel/event_teams/jobs/{job}/bill): one cost of the event. Needs $job, $booking, $accounts, $account, $today, $key. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('event_teams.bill.title', ['name' => $job->team->party?->name])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.event_costs.event', $booking) }}" class="btn-link !px-0">← {{ $booking->title }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('event_teams.bill.title', ['name' => $job->team->party?->name]) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $booking->title }} · {{ Display::date($booking->event_on) }}@if ($job->words) · {{ $job->words }}@endif</p>
    @if ($job->isBilled())<p class="card max-w-2xl">{{ __('event_costs.errors.billed', ['number' => $job->voucher->number]) }} <a href="{{ route('panel.event_costs.show', $job->voucher_id) }}" class="underline">{{ $job->voucher->number }}</a></p>
    @elseif ($job->state === 'off')<p class="card max-w-2xl">{{ __('event_costs.errors.job_off') }}</p>
    @else
        <form method="POST" action="{{ route('panel.event_teams.bill.store', $job) }}" enctype="multipart/form-data" class="card max-w-2xl space-y-4" data-event-cost novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            <x-form.number name="amount" :label="__('event_teams.bill.amount')" :value="$job->agreed_paisa ? Money::toTaka($job->agreed_paisa) : null" :help="$job->agreed_paisa ? __('event_teams.bill.agreed', ['sum' => Money::show($job->agreed_paisa)]) : null" class="text-lg" required />
            @include('event_costs::partials.pay')
            <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('event_teams.bill.save') }}</button>
        </form>
        @include('event_costs::partials.script')
    @endif
</x-layouts.panel>
