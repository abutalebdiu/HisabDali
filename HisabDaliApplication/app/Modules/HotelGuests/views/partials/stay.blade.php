{{-- M69.03 The guests of a stay, on the page of the booking (@include from HotelStays). Needs $stay. Only with service.hotel.guest.view. Added by hand (batch 41). --}}
@php use App\Modules\HotelGuests\Support\Guests; use App\Modules\HotelGuests\Support\GuestSettings; use App\Modules\HotelGuests\Support\PaperGate; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; @endphp
@if (Access::allows('service.hotel.guest.view') && ! $stay->isOff())
@php
    $guests = Guests::of($stay); $write = Access::allows('service.hotel.guest.manage'); $see = Access::allows('service.hotel.guest.paper'); $open = PaperGate::open(CurrentBusiness::get()); $w = fn (string $k, array $v = []) => __('hotel_guests.stay.'.$k, $v);
    $here = $stay->state === 'in'; $foreign = $guests->contains(fn ($g) => $g->foreign); $bad = $errors->has('form_d_on');
@endphp
<section class="card" id="guests">
    <h2 class="font-semibold">{{ $w('title') }} <span class="text-sm font-normal text-gray-600">{{ $w('written', ['n' => Display::number($guests->count()), 'people' => Display::number($stay->people())]) }}</span></h2>
    @if ($guests->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ $w('none') }}</p>@endif
    <ul class="divide-y divide-gray-100">@foreach ($guests as $guest)
        @php $words = $guest->words(); $road = match (true) { filled($words['from']) && filled($words['to']) => $w('road', ['from' => $words['from'], 'to' => $words['to']]), filled($words['from']) => $w('road_from', ['from' => $words['from']]), filled($words['to']) => $w('road_to', ['to' => $words['to']]), default => '' }; @endphp
        <li class="py-3 text-sm"><p class="flex justify-between gap-3"><span class="min-w-0 break-words text-base font-medium">{{ $words['name'] }}</span>@if ($guest->room)<span class="shrink-0">{{ __('hotel_desk.rooms', ['rooms' => $guest->room->label()]) }}</span>@endif</p>
            <p class="text-gray-700">{{ collect([$guest->is_first ? $w('first') : null, $guest->party_id !== null ? $w('booker') : null, $guest->age_group === 'child' ? __('hotel_guests.options.age_group.child') : null, $words['relation'], $guest->foreign ? $words['country'] : null, $road, $guest->why ? __('hotel_guests.options.why.'.$guest->why) : null])->filter(fn ($v) => filled($v))->implode(' · ') }}</p>
            <p class="text-gray-600">{{ collect([$guest->in_at ? $w('in_at', ['time' => Guests::time($guest->in_at)]) : null, $guest->leftAt() ? $w('left_at', ['time' => Guests::time($guest->leftAt())]) : null, $guest->seen_kind ? $w('saw', ['paper' => __('hotel_papers.kinds.'.$guest->seen_kind)]) : null, $guest->seen_same ? $w('same') : null, $guest->signed ? $w('signed') : null, $guest->paper ? __('hotel_papers.paper.kept') : null])->filter()->implode(' · ') }}</p>
            @if ($guest->foreign && $guest->in_at)<div class="mt-1">@if ($guest->form_d_on)<p>{{ __('hotel_guests.form_d.sent', ['day' => Display::date($guest->form_d_on)]) }}</p>
                @if ($write)<form method="POST" action="{{ route('panel.hotel_guests.form_d', $guest) }}">@csrf<input type="hidden" name="undo" value="1"><button type="submit" class="btn-link !px-0">{{ __('hotel_guests.form_d.undo') }}</button></form>@endif
                @else<p class="text-amber-800">{{ __('hotel_guests.form_d.waits') }}</p>
                @if ($write)<form method="POST" action="{{ route('panel.hotel_guests.form_d', $guest) }}" class="mt-1 flex flex-wrap items-end gap-2" novalidate>@csrf<div><label for="form_d_{{ $loop->index }}" class="label">{{ __('hotel_guests.fields.form_d_on') }}</label><input type="date" id="form_d_{{ $loop->index }}" name="form_d_on" value="{{ GuestSettings::today() }}" max="{{ GuestSettings::today() }}" class="input"></div><button type="submit" class="btn-secondary">✓ {{ __('hotel_guests.form_d.button') }}</button></form>@if ($bad)<p class="error">{{ $errors->first('form_d_on') }}</p>@endif @endif @endif</div>@endif
            <p class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1">
                @if ($write)<a href="{{ route('panel.hotel_guests.edit', $guest) }}" class="btn-link !px-0">{{ $w('edit') }}</a>@endif
                @if ($open && $guest->in_at && ($write || ($see && $guest->paper)))<a href="{{ route('panel.hotel_guests.paper', $guest) }}" class="btn-link !px-0">{{ __($guest->paper && $see ? 'hotel_papers.paper.open' : 'hotel_papers.paper.write') }}</a>@endif</p>
            @if ($write && $here && $guest->in_at && $guests->count() > 1)<form method="POST" action="{{ route('panel.hotel_guests.left', $guest) }}">@csrf @if ($guest->out_at)<input type="hidden" name="here" value="1">@endif<button type="submit" class="btn-link !px-0">{{ $w($guest->out_at ? 'back' : 'left') }}</button></form>@endif
            @if (! $open && $see && $guest->paper)<details><summary class="cursor-pointer text-red-700">{{ __('hotel_papers.paper.clear') }}</summary>@include('hotel_guests::partials.clear')</details>@endif
        </li>@endforeach</ul>
    @if ($foreign)<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><strong>{{ __('hotel_guests.form_d.title') }}.</strong> {{ __('hotel_guests.form_d.rule') }}</p>@endif
    @if ($write)<p class="mt-3"><a href="{{ route('panel.hotel_guests.create', $stay) }}" class="btn-secondary">{{ $w('add') }}</a></p>
        @if ($here)<details class="mt-3 border-t border-gray-100 pt-3"><summary class="cursor-pointer text-sm text-red-700">{{ $w('undo') }}</summary><p class="help mt-1">{{ $w('undo_help') }}</p><form method="POST" action="{{ route('panel.hotel_desk.undo', $stay) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ $w('undo_button') }}</button></form></details>@endif
    @endif
    @unless ($open)<p class="mt-3 text-xs text-gray-600">{{ __('hotel_papers.closed') }}</p>@endunless
</section>
@endif
