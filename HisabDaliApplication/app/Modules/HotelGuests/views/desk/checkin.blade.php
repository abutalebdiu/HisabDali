{{-- M69.03 The check-in: how many came and at least the first guest. Which paper was looked at, never its number. Needs what HotelDeskController::form gives. Added by hand (batch 41). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('hotel_desk.'.$k, $v); $f = fn (string $k) => __('hotel_guests.fields.'.$k); $late = $stay->arrive_on->toDateString() < $today; @endphp
<x-layouts.panel :title="$w('check_in')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.hotel_desk.index') }}" class="btn-link !px-0">← {{ $w('in.back') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('in.title', ['name' => $stay->guest()]) }}</h1>
    <p class="mb-3 text-gray-700">{{ $w('rooms', ['rooms' => $stay->roomsLabel()]) }} · {{ $stay->daysLabel() }}</p>
    @if ($stay->arrive_on->toDateString() > $today)<p class="alert-error mb-3 max-w-3xl" role="status">{{ $w('in.early', ['day' => Display::date($stay->arrive_on)]) }}</p>@endif
    @if ($dirty->isNotEmpty())<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">{{ $w('dirty', ['rooms' => $dirty->map(fn ($r) => $r->label())->implode(', ')]) }}</p>@endif
    @error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.hotel_desk.checkin', $stay) }}" class="max-w-3xl space-y-4" novalidate autocomplete="off">@csrf
        <section class="card"><h2 class="mb-2 font-semibold">{{ $w('in.people') }} <span class="text-sm font-normal text-gray-600">{{ $w('in.booked', ['people' => $stay->peopleLabel()]) }}</span></h2>
            <div class="grid grid-cols-2 gap-3"><x-form.text name="adults" :label="$f('adults')" :value="$stay->adults" inputmode="numeric" maxlength="3" required /><x-form.text name="children" :label="$f('children')" :value="$stay->children" inputmode="numeric" maxlength="3" /></div>
            @if ($errors->has('fits') || old('fits'))<x-form.checkbox name="fits" :label="$w('in.fits')" />@endif
            @if ($late)<div class="mt-3"><x-form.date name="day" :label="$f('in')" :value="$today" :max="$today" /></div>@elseif ($errors->has('day'))<p class="error">{{ $errors->first('day') }}</p>@endif
        </section>
        <p class="text-sm text-gray-600">{{ $w('in.help') }}</p>
        @for ($i = 0; $i < $rows; $i++)
            <fieldset class="card"><legend class="float-left mb-2 w-full font-semibold">{{ $i === 0 ? $w('in.first') : $w('in.other', ['n' => Display::number($i + 1)]) }}</legend><div class="clear-both"></div>
                @include('hotel_guests::hotel_guests._form', ['at' => 'guests['.$i.']', 'guest' => $guests[$i] ?? null, 'first' => $i === 0, 'name' => $i === 0 ? $stay->guest() : null])</fieldset>
        @endfor
        <div class="card">@include('hotel_guests::partials.privacy')
            <div class="mt-3 flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ $w('in.button') }}</button><button type="submit" name="more" value="1" class="btn-secondary">{{ $w('in.more') }}</button></div></div>
    </form>
</x-layouts.panel>
