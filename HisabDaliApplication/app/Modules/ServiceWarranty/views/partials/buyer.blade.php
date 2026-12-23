{{--
    M81.13 The warranty on the buyer's page of a booking: what it covers and until when, "আবার আসুন", and what came of it; on the page of a free
    visit where it belongs to. Needs $booking; loads the rest itself. Added by hand (batch 24).
--}}
@php
    use App\Modules\ServiceBookings\Models\ServiceBooking as B; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceWarranty\Support\Claims; use App\Modules\ServiceWarranty\Support\Visits;
    use App\Modules\ServiceWarranty\Support\Warranty; use App\Modules\ServiceWarranty\Support\WarrantyRules; use App\Support\Display;
    $warrantyFree = Visits::isFree($booking);
    if (! $warrantyFree && $booking->state === B::DONE) { Claims::settle($booking); }
    $warrantyUntil = $warrantyFree || $booking->state !== B::DONE ? null : Warranty::until($booking);
    $claims = $warrantyUntil === null ? collect() : Claims::of($booking);
    $whyNot = $warrantyUntil === null ? null : Claims::whyNot($booking);
    $b = fn (string $key, array $fill = []) => __('service_warranty.buyer.'.$key, $fill + ['provider' => $booking->provider_name]);
    $card = 'mt-5 rounded-2xl border bg-white p-5 shadow-sm';
@endphp
@if ($warrantyFree)
    <section class="{{ $card }} border-teal-500" id="warranty">
        <h2 class="font-semibold text-gray-900">{{ __('service_warranty.free') }}</h2>
        <p class="mt-1 text-sm text-gray-700">{{ $b(in_array($booking->state, [B::CANCELLED, B::LAPSED], true) ? ($booking->close_reason === 'warranty' ? 'visit_over' : 'visit_failed') : 'is_visit') }}</p>
        @if ($booking->isGoingOn())<p class="mt-1 text-sm text-gray-600">{{ $b('quote_note') }}</p>@endif
        <a href="{{ route('services.booking', $booking->original->number) }}#warranty" class="mt-2 inline-flex h-10 items-center font-medium text-teal-700 hover:underline">{{ $b('first') }}</a>
    </section>
@elseif ($warrantyUntil !== null)
    <section class="{{ $card }} border-gray-200" id="warranty">
        <h2 class="font-semibold text-gray-900">{{ __('service_warranty.title') }}</h2>
        <p class="mt-1 text-sm font-medium text-gray-900">{{ __('service_warranty.'.($warrantyUntil->isFuture() ? 'until' : 'was_until'), ['time' => W::time($warrantyUntil)]) }}</p>
        <p class="mt-1 text-sm text-gray-600">{{ __('service_warranty.covers') }}</p>
        @if ($whyNot === null)
            <details class="mt-3" @if ($errors->hasAny(['claim', 'claim_words', 'claim_photos', 'claim_photos.*'])) open @endif>
                <summary class="flex h-12 w-full cursor-pointer items-center justify-center rounded-xl border border-teal-600 px-6 font-semibold text-teal-700 hover:bg-teal-50 sm:w-auto">{{ $b('button') }}</summary>
                <form method="POST" action="{{ route('services.warranty.ask', $booking->number) }}" enctype="multipart/form-data" class="mt-3 max-w-md space-y-3" novalidate>
                    @csrf
                    <input type="hidden" name="form_key" value="{{ old('form_key', (string) Str::uuid()) }}">
                    <p class="text-sm text-gray-700">{{ $b('intro', ['hours' => Display::number(WarrantyRules::hours())]) }} {{ $b('count', ['left' => Display::number(max(1, WarrantyRules::most() - $claims->where('state', '!=', 'taken_back')->count()))]) }}</p>
                    <x-form.textarea name="claim_words" :label="__('service_warranty.fields.words')" :help="__('service_warranty.words_help')" minlength="5" maxlength="500" required />
                    @if ((int) ServiceSettings::get('photos_max') > 0)<div><label for="claim_photos" class="label">{{ __('service_warranty.fields.photos') }}</label><input type="file" id="claim_photos" name="claim_photos[]" multiple accept=".jpg,.jpeg,.png,.webp" class="block w-full text-sm">@foreach (['claim_photos', 'claim_photos.0', 'claim_photos.1', 'claim_photos.2'] as $key)@error($key)<p class="error">{{ $message }}</p>@enderror @endforeach</div>@endif
                    <button type="submit" class="inline-flex h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700 sm:w-auto">{{ $b('send') }}</button>
                </form>
            </details>
        @elseif (in_array($whyNot[0], ['many', 'no_provider'], true))
            <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('service_warranty.errors.'.$whyNot[0], $whyNot[1]) }}</p>
        @endif
        @foreach ($claims as $claim)
            <div class="mt-3 rounded-xl bg-gray-50 p-4 text-sm">
                <p class="flex flex-wrap items-center justify-between gap-2"><span class="text-xs text-gray-500">{{ W::time($claim->asked_at) }}</span> @include('service_warranty::partials.state')</p>
                <p class="mt-1 whitespace-pre-line break-words text-gray-900">{{ $claim->words }}</p>
                @include('service_warranty::partials.photos', ['src' => fn (string $id) => route('services.warranty.photo', [$booking->number, $id])])
                @if ($claim->state === 'asked')
                    <p class="mt-2 text-gray-700">{{ $b('waits', ['time' => W::time($claim->answer_by)]) }}</p>
                    <form method="POST" action="{{ route('services.warranty.take_back', [$booking->number, $claim->getKey()]) }}" class="mt-2">@csrf<button type="submit" class="inline-flex h-10 items-center rounded-lg border border-gray-300 bg-white px-3 text-gray-700 hover:bg-gray-50">{{ $b('take_back') }}</button></form>
                @endif
                @if ($claim->reason)<p class="mt-2 text-gray-700">{{ __('service_warranty.reasons.'.$claim->reason) }}: {{ $claim->reason_words }}</p>@endif
                @if ($claim->visit)
                    @if ($claim->visit->isGoingOn())<p class="mt-2 font-medium text-gray-900">{{ $b('comes', ['when' => W::when($claim->visit->day, $claim->visit->slot)]) }}</p>@endif
                    <a href="{{ route('services.booking', $claim->visit->number) }}" class="mt-1 inline-flex h-10 items-center font-medium text-teal-700 hover:underline">{{ $b('open_visit') }}</a>
                @endif
                @if ($claim->complaint)<a href="{{ route('complaints.show', $claim->complaint->number) }}" class="mt-1 flex h-10 items-center font-medium text-teal-700 hover:underline">{{ $claim->complaint->isOpen() ? $b('complaint', ['number' => $claim->complaint->number]) : $claim->complaint->number.' · '.$claim->complaint->stateLabel() }}</a>@endif
            </div>
        @endforeach
    </section>
@endif
