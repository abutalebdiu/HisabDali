{{--
    M81.15 On the provider's page of a booking: what HisabDali did with it and why, complaints between the two, and writing to HisabDali about the
    buyer. Needs $booking. Added by hand (batch 23).
--}}
@php
    use App\Modules\Complaints\Models\Complaint; use App\Modules\Complaints\Support\Complaints; use App\Modules\Complaints\Support\ServiceComplaints; use App\Modules\ServiceBoard\Support\BoardActs; use App\Modules\ServiceBookings\Support\BookingWords as W;
    use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $businessId = (string) CurrentBusiness::get()->getKey();
    $told = BoardActs::told($booking, $businessId);
    $made = ServiceComplaints::of($booking, $businessId);
    $w = fn (string $key, array $fill = []) => Complaint::wordsFor(true, 'panel.'.$key, $fill);
    $write = Access::allows('commerce.service.booking.answer') && ! $made->contains(fn (Complaint $c) => $c->isOpen() && $c->isBy(Complaint::SELLER))
        && ServiceComplaints::until($booking)?->isPast() !== true && ServiceComplaints::ask($booking, $businessId) !== null;
@endphp
@if ($told->isNotEmpty())
    <section class="card border-indigo-200 bg-indigo-50 text-sm">
        <h2 class="font-semibold">{{ __('service_board.told.title') }}</h2>
        <ul class="mt-2 space-y-2">@foreach ($told as $note)<li><span class="font-medium">{{ __('service_board.told.'.$note->kind) }}</span> {{ $note->body }} <span class="block text-xs text-gray-500">{{ W::time($note->created_at) }}</span></li>@endforeach</ul>
    </section>
@endif
@if ($made->isNotEmpty() || $write)
    <section @class(['card text-sm', 'border-amber-300 bg-amber-50' => $made->contains(fn (Complaint $c) => $c->isOpen())]) id="complaint">
        @if ($made->isNotEmpty())
            <h2 class="font-semibold">{{ $w('on_booking') }}</h2>
            <ul class="mt-2 space-y-1">
                @foreach ($made as $row)
                    <li class="flex flex-wrap items-center gap-2"><a href="{{ route('panel.complaints.show', $row->number) }}" class="btn-link !px-0 font-mono">{{ $row->number }}</a> {{ $row->kindLabel() }}@if ($row->isBy(Complaint::SELLER)) ({{ $w('yours') }})@endif @include('complaints::partials.state', ['complaint' => $row])</li>
                @endforeach
            </ul>
            @if (ServiceSettings::get('online_on') && $made->contains(fn (Complaint $c) => $c->isOpen() && $c->isBy(Complaint::BUYER)))<p class="mt-2 text-xs text-gray-600">{{ $w('money_waits') }}</p>@endif
        @endif
        @if ($write)
            <details @class(['mt-3' => $made->isNotEmpty()]) @if ($errors->hasAny(['kind', 'body', 'photos', 'photos.*'])) open @endif>
                <summary class="cursor-pointer text-sm font-medium">{{ $w('about_buyer') }}</summary>
                <form method="POST" action="{{ route('panel.service_bookings.complaint', $booking->number) }}" enctype="multipart/form-data" class="mt-3 max-w-md space-y-3" novalidate>
                    @csrf
                    <p class="text-sm text-gray-600">{{ $w('about_buyer_help', ['hours' => Display::number(Complaints::dueHours(true))]) }}</p>
                    <x-form.select name="kind" id="complaint_kind" :label="__('complaint.fields.kind')" :options="Complaint::kindWords(Complaint::PROVIDER_KINDS, true)" required />
                    @include('complaints::partials.words', ['id' => 'complaint', 'service' => true])
                    <button type="submit" class="btn-primary">{{ $w('send') }}</button>
                </form>
            </details>
        @endif
    </section>
@endif
