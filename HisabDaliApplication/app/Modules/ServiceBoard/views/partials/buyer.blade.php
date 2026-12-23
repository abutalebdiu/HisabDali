{{--
    M81.15 On the buyer's page of a booking: what HisabDali did with it and why, whom to call in danger while somebody is there, complaints about it
    and the form for one (from the provider's yes until some days after the end). Needs $booking. Added by hand (batch 23).
--}}
@php
    use App\Modules\Complaints\Models\Complaint; use App\Modules\Complaints\Support\Complaints; use App\Modules\Complaints\Support\ServiceComplaints; use App\Modules\ServiceBoard\Support\BoardActs; use App\Modules\ServiceBookings\Models\ServiceBooking as B;
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display;
    $told = BoardActs::told($booking);
    $made = ServiceComplaints::of($booking);
    $busy = $made->filter(fn (Complaint $c) => $c->isOpen() && $c->isBy(Complaint::BUYER))->map(fn (Complaint $c) => (string) $c->business_id)->all();
    $until = ServiceComplaints::until($booking);
    $about = $until?->isPast() ? collect() : ServiceComplaints::providers($booking)->reject(fn ($a) => in_array((string) $a->business_id, $busy, true))->values();
    $w = fn (string $key, array $fill = []) => Complaint::wordsFor(true, 'buyer.'.$key, $fill);
    // Somebody is on the way or in the house, or should be there by now.
    $near = in_array($booking->state, [B::ON_THE_WAY, B::STARTED], true) || ($booking->state === B::CONFIRMED && $booking->starts_at->copy()->subHour()->isPast());
@endphp
@if ($told->isNotEmpty())
    <section class="mt-5 rounded-2xl border border-indigo-200 bg-indigo-50 p-5 text-sm text-indigo-950 shadow-sm">
        <h2 class="font-semibold">{{ __('service_board.told.title') }}</h2>
        <ul class="mt-2 space-y-2">@foreach ($told as $note)<li><span class="font-medium">{{ __('service_board.told.'.$note->kind) }}</span> {{ $note->body }} <span class="block text-xs text-indigo-700">{{ W::time($note->created_at) }}</span></li>@endforeach</ul>
    </section>
@endif
@if ($near)
    <section class="mt-5 rounded-2xl border border-red-200 bg-white p-5 text-sm shadow-sm">
        <h2 class="font-semibold text-red-800">{{ $w('danger_title') }}</h2>
        <p class="mt-1 text-gray-700">{{ $w('danger') }}</p>
        <a href="tel:999" class="mt-3 inline-flex h-12 w-full items-center justify-center rounded-xl border border-red-600 px-6 font-semibold text-red-700 hover:bg-red-50 sm:w-auto">{{ $w('danger_call') }}</a>
    </section>
@endif
@if ($made->isNotEmpty() || $about->isNotEmpty())
    <section class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" id="complaint">
        <h2 class="font-semibold text-gray-900">{{ $w('title') }}</h2>
        @foreach ($made as $row)
            <p class="mt-3 flex flex-wrap items-center gap-2 rounded-xl bg-gray-50 px-4 py-3 text-sm">
                <span class="font-medium text-gray-900">{{ $w($row->isOpen() ? 'open' : 'past', ['number' => $row->number]) }}</span>@if ($row->isBy(Complaint::SELLER)) <span class="text-xs text-gray-600">({{ __('complaint_service.from_provider') }})</span>@endif @include('complaints::partials.state', ['complaint' => $row])
                <a href="{{ route('complaints.show', $row->number) }}" class="btn-link ml-auto !px-0">{{ $w('see') }}</a>
            </p>
        @endforeach
        @if ($about->isNotEmpty())
            <details class="mt-3" @if ($errors->hasAny(['kind', 'body', 'photos', 'photos.*', 'provider'])) open @endif>
                <summary class="flex h-12 cursor-pointer items-center font-medium text-gray-700 hover:text-gray-900">{{ $w('ask') }}</summary>
                <form method="POST" action="{{ route('services.booking.complaint', $booking->number) }}" enctype="multipart/form-data" class="mt-3 max-w-md space-y-3" novalidate>
                    @csrf
                    <p class="text-sm text-gray-600">{{ $w('help', ['seller' => Display::number(Complaints::answerHours(true)), 'hours' => Display::number(Complaints::dueHours(true))]) }} {{ $w('words_only') }}@if ($until) {{ $w('until', ['time' => W::time($until)]) }}@endif</p>
                    @if ($about->count() > 1)<x-form.select name="provider" :label="$w('who')" :options="$about->mapWithKeys(fn ($a) => [(string) $a->business_id => $a->provider_name])->all()" required />@else<input type="hidden" name="provider" value="{{ $about->first()->business_id }}">@endif
                    <x-form.select name="kind" id="complaint_kind" :label="__('complaint.fields.kind')" :options="Complaint::kindWords(Complaint::SERVICE_KINDS, true)" required />
                    @include('complaints::partials.words', ['id' => 'complaint', 'service' => true])
                    <button type="submit" class="btn-primary h-12 w-full sm:w-auto">{{ $w('send') }}</button>
                </form>
            </details>
        @endif
    </section>
@endif
