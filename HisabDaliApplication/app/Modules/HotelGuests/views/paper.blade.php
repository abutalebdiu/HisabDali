{{-- M69.03 The identity paper of one guest, only while the gate is open. Number and pictures are shown only to $see; the whole number after a press that is written down. Needs $guest, $paper (or null), $gate, $number (or null), $see. Added by hand (batch 41). --}}
@php
    use App\Modules\HotelGuests\Models\HotelGuest; use App\Modules\HotelGuests\Models\HotelGuestPaper; use App\Modules\HotelGuests\Support\GuestPapers; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('hotel_papers.paper.'.$k, $v); $f = fn (string $k) => __('hotel_papers.fields.'.$k); $words = $paper && $see ? $paper->words() : ['valid_until' => null, 'visa' => null];
    $on = $paper ? GuestPapers::deleteOn($paper) : null; $kinds = collect(HotelGuest::PAPERS)->mapWithKeys(fn ($k) => [$k => __('hotel_papers.kinds.'.$k)])->all();
@endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.hotel_stays.show', $guest->stay_id) }}" class="btn-link !px-0">← {{ $w('back') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('of', ['name' => $guest->name()]) }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $w('help', ['n' => Display::number($gate->keep_days)]) }}</p>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    @if ($paper)<section class="card mb-4 max-w-2xl text-sm">
        <p class="text-base font-medium">{{ $see ? $kinds[$paper->kind] : $w('kept') }}</p>
        @if ($see)<p class="text-base">{{ $number !== null ? $number : $w('last', ['n' => $paper->number_last4]) }}</p>
            @if ($words['valid_until'])<p>{{ $f('valid_until') }}: {{ Display::date(CarbonImmutable::parse($words['valid_until'])) }}</p>@endif
            @if ($words['visa'])<p>{{ $f('visa') }}: {{ $words['visa'] }}</p>@endif
            @if ($number === null)<form method="POST" action="{{ route('panel.hotel_guests.paper.number', $guest) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ $w('whole') }}</button><p class="help mt-1">{{ $w('whole_help') }}</p></form>@endif
            @foreach (array_keys(HotelGuestPaper::PICTURES) as $kind)@if ($paper->has($kind))<p class="mt-2"><a href="{{ route('panel.hotel_guests.paper.picture', [$guest, $kind]) }}" target="_blank" rel="noopener nofollow" class="btn-secondary">{{ $f($kind) }}: {{ $w('look') }}</a></p>@endif @endforeach
        @else<p class="text-gray-600">{{ $w('hidden') }}</p>@endif
        <p class="mt-2 text-gray-600">{{ $on ? $w('goes', ['day' => Display::date(CarbonImmutable::parse($on))]) : $w('goes_later', ['n' => Display::number(GuestPapers::days($paper))]) }}</p>
    </section>@endif
    @if (Access::allows('service.hotel.guest.manage'))
    <form method="POST" action="{{ route('panel.hotel_guests.paper.update', $guest) }}" enctype="multipart/form-data" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf @method('PUT')
        <x-form.select name="kind" :label="$f('kind')" :value="$see ? ($paper?->kind ?? $guest->seen_kind) : $guest->seen_kind" :options="$kinds" required />
        <div><label for="number" class="label">{{ $f('number') }}</label><input type="text" id="number" name="number" value="" autocomplete="off" maxlength="40" @class(['input', 'input-error' => $errors->has('number')])>@if ($paper)<p class="help">{{ $w('keep') }}</p>@endif @error('number')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
        <x-form.date name="valid_until" :label="$f('valid_until')" :value="$words['valid_until']" />
        @if ($guest->foreign)<x-form.text name="visa" :label="$f('visa')" :value="$words['visa']" :help="$w('foreign')" maxlength="120" />@endif
        @if ($gate->pictures)<fieldset><legend class="font-medium">{{ $w('pictures') }}</legend><p class="help">{{ $w('pictures_help') }}</p>
            <div class="mt-2 space-y-3">@foreach (array_keys(HotelGuestPaper::PICTURES) as $kind)
                <div><label for="{{ $kind }}" class="label">{{ $f($kind) }}</label>@if ($see && $paper?->has($kind))<label class="mb-1 flex items-center gap-2 text-sm"><input type="checkbox" name="drop[]" value="{{ $kind }}" class="h-5 w-5 rounded border-gray-300"> {{ $w('drop') }}</label>@endif
                    <input type="file" id="{{ $kind }}" name="{{ $kind }}" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm">@error($kind)<p class="error" role="alert">{{ $message }}</p>@enderror</div>
            @endforeach</div></fieldset>@endif
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>@endif
    @if ($paper && $see)<details class="card mt-4 max-w-2xl"><summary class="cursor-pointer text-sm text-red-700">{{ $w('clear') }}</summary>@include('hotel_guests::partials.clear')</details>@endif
</x-layouts.panel>
