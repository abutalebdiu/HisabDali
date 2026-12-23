{{--
    M44.03 The boxes of a plan of instalments: all on one day, a first sum and
    then every month, or own days and sums. All three stand on the page, so it
    works without javascript; the chosen one is unfolded and counts. Needs $today, $rows (list
    of {due_on, paisa} to begin the own rows with), $kind. Added by hand (batch 27).
--}}
@php
    use App\Modules\TravelBookings\Support\BookingWords;
    $picked = old('plan', $kind);
    $n = max(4, count($rows) + 2, count((array) old('rows', [])));
@endphp
<div class="space-y-3">
    @foreach (['once', 'months', 'own'] as $one)
        <div class="rounded-lg border border-gray-200 p-3">
            <input type="radio" id="plan_{{ $one }}" name="plan" value="{{ $one }}" class="peer h-4 w-4 border-gray-300 align-middle text-emerald-600" @checked($picked === $one)>
            <label for="plan_{{ $one }}" class="ml-1 font-medium">{{ __('travel_bookings.plans.'.$one) }}</label>
            <div class="mt-2 hidden peer-checked:block">
                @if ($one === 'once')
                    <div class="max-w-xs"><x-form.date name="on_day" :label="__('travel_bookings.fields.on_day')" :value="$today" /></div>
                @elseif ($one === 'months')
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-form.number name="first" :label="__('travel_bookings.fields.first')" :help="__('travel_bookings.help.first')" />
                        <x-form.number name="times" :label="__('travel_bookings.fields.times')" :decimals="0" />
                        <x-form.date name="from_on" :label="__('travel_bookings.fields.from_on')" :help="__('travel_bookings.help.from_on')" />
                    </div>
                @else
                    <p class="help">{{ __('travel_bookings.help.own') }}</p>
                    <div class="mt-2 space-y-2">
                        @for ($i = 0; $i < $n; $i++)
                            <div class="grid grid-cols-2 gap-2 sm:max-w-md">
                                <div><input type="date" name="rows[{{ $i }}][due_on]" value="{{ old('rows.'.$i.'.due_on', $rows[$i]['due_on'] ?? '') }}" class="input" aria-label="{{ __('travel_bookings.fields.day') }}">@error('rows.'.$i.'.due_on')<p class="error">{{ $message }}</p>@enderror</div>
                                <div><input type="text" inputmode="decimal" name="rows[{{ $i }}][amount]" value="{{ old('rows.'.$i.'.amount', isset($rows[$i]) ? \App\Support\Display::number(BookingWords::short($rows[$i]['paisa'])) : '') }}" class="input" placeholder="{{ __('travel_bookings.fields.taka') }}" aria-label="{{ __('travel_bookings.fields.taka') }}">@error('rows.'.$i.'.amount')<p class="error">{{ $message }}</p>@enderror</div>
                            </div>
                        @endfor
                    </div>
                @endif
            </div>
        </div>
    @endforeach
    @foreach (['plan', 'rows'] as $field) @error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
</div>
