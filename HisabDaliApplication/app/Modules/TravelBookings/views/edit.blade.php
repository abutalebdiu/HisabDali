{{-- M44.03 People, prices, discount or group of a booking changed (/panel/travel_bookings/{booking}/edit?group=). Needs what BookingController::edit gives. Added by hand (batch 27). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\TravelBookings\Support\BookingWords; use App\Support\Display;
    $moved = ! $group->is($booking->group); $seat = $seats[(string) $group->getKey()]; $offered = $group->prices->where('active', true);
    $options = $offered->mapWithKeys(fn ($p) => [(string) $p->getKey() => $p->label().' · '.$p->priceText()])->all();
@endphp
<x-layouts.panel :title="__('travel_bookings.edit_title')">
    <p class="text-sm"><a href="{{ route('panel.travel_bookings.show', $booking) }}" class="hover:underline">{{ Display::digits($booking->number()) }} · {{ $booking->party?->name }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('travel_bookings.edit_title') }}</h1>

    @if ($groups->count() > 1)
        <form method="GET" action="{{ route('panel.travel_bookings.edit', $booking) }}" class="card mb-4 flex max-w-3xl flex-wrap items-end gap-2">
            <div class="min-w-0 flex-1"><label for="group" class="label">{{ __('travel_bookings.fields.group_id') }}</label><select id="group" name="group" class="input">@foreach ($groups as $one)<option value="{{ $one->getKey() }}" @selected($one->is($group))>{{ $one->label() }} · {{ __('travel_bookings.seats_left', ['left' => Display::number($seats[(string) $one->getKey()]['left'])]) }}</option>@endforeach</select></div>
            <button type="submit" class="btn-secondary">{{ __('travel_bookings.buttons.show_group') }}</button>
        </form>
    @endif

    <form method="POST" action="{{ route('panel.travel_bookings.review', $booking) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf <input type="hidden" name="group_id" value="{{ $group->getKey() }}">
        @foreach (['group_id', 'booking', 'lines', 'who', 'seen'] as $field) @error($field)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($moved)<p class="card !border-amber-300 text-sm">{{ __('travel_bookings.help.moved', ['group' => $group->label()]) }}</p>@endif

        <section class="card" aria-labelledby="lines-title">
            <h2 id="lines-title" class="font-semibold">{{ __('travel_bookings.parts.who') }}</h2>
            <p class="help">{{ __('travel_bookings.help.lines') }}</p>
            <ul class="mt-1 divide-y divide-gray-100">
                @foreach ($booking->lines as $i => $one)
                    @php $id = (string) $one->getKey(); @endphp
                    <li class="py-3">
                        <p class="font-medium">{{ $names && $one->who() ? $one->who() : __('travel_bookings.person', ['n' => Display::number($i + 1)]) }}</p>
                        <p class="text-sm text-gray-600">{{ $one->priceLabel() }} · {{ Money::show($one->price_paisa) }}</p>
                        <div class="mt-1 flex flex-wrap items-end gap-3">
                            <div class="min-w-0 flex-1"><label for="price_{{ $id }}" class="label">{{ __('travel_bookings.fields.price') }}</label>
                                <select id="price_{{ $id }}" name="lines[{{ $id }}][price_id]" class="input"><option value="">{{ __($moved ? 'ui.select_one' : 'travel_bookings.same_price') }}</option>@foreach ($options as $key => $text)@if ($moved || $key !== (string) $one->price_id)<option value="{{ $key }}" @selected(old('lines.'.$id.'.price_id') === $key)>{{ $text }}</option>@endif @endforeach</select></div>
                            <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="lines[{{ $id }}][out]" value="1" class="h-4 w-4 rounded border-gray-300 text-emerald-600" @checked(old('lines.'.$id.'.out'))> {{ __('travel_bookings.drops_out') }}</label>
                        </div>
                        @error('lines.'.$id.'.price_id')<p class="error">{{ $message }}</p>@enderror
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="card" aria-labelledby="more-title">
            <h2 id="more-title" class="font-semibold">{{ __('travel_bookings.parts.more') }}</h2>
            <p class="text-sm text-gray-600">{{ __('travel_bookings.seats_left', ['left' => Display::number($seat['left'])]) }}</p>
            <div class="mt-1 divide-y divide-gray-100">
                @foreach ($offered as $price)
                    <div class="flex items-center justify-between gap-3 py-2"><label for="count_{{ $price->getKey() }}" class="min-w-0"><span class="block font-medium">{{ $price->label() }}</span><span class="block text-sm text-gray-600">{{ $price->priceText() }}</span></label>
                        <input type="text" inputmode="numeric" id="count_{{ $price->getKey() }}" name="counts[{{ $price->getKey() }}]" value="{{ old('counts.'.$price->getKey()) }}" class="input !w-20 text-center" placeholder="{{ Display::number(0) }}"></div>
                    @error('counts.'.$price->getKey())<p class="error">{{ $message }}</p>@enderror
                @endforeach
            </div>
            @error('counts')<p class="error" role="alert">{{ $message }}</p>@enderror
        </section>

        <section class="card space-y-3">
            <div class="max-w-xs"><x-form.number name="discount" :label="__('travel_bookings.fields.discount')" :value="$booking->discount_paisa > 0 ? BookingWords::short($booking->discount_paisa) : null" :help="$limit === null ? null : __('travel_bookings.help.limit', ['limit' => Display::number(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'))])" /></div>
            <x-form.textarea name="note" :label="__('travel_bookings.fields.note')" :value="$booking->note" rows="2" maxlength="500" />
        </section>
        <button type="submit" class="btn-primary">{{ __('travel_bookings.buttons.review') }}</button>
    </form>
</x-layouts.panel>
