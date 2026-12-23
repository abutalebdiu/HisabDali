{{-- M39.04 The quick list of what the road costs: an amount and a word for each. Needs $form. Added by hand (batch 24). --}}
@php use App\Modules\Trips\Support\TripSettings; use App\Support\Display; $mine = old('form') === $form; @endphp
<ul class="divide-y divide-gray-100 rounded-lg border border-gray-200">
    @foreach (TripSettings::COSTS as $cost)
        @php $wrong = $mine ? ($errors->first('costs.'.$cost.'.amount') ?: $errors->first('costs.'.$cost.'.note')) : ''; @endphp
        <li class="grid grid-cols-[1fr_7rem] items-center gap-2 px-3 py-2 sm:grid-cols-[10rem_8rem_1fr]">
            <label for="{{ $form }}-{{ $cost }}" class="text-sm">{{ __('trips.costs.'.$cost) }}</label>
            <input type="text" id="{{ $form }}-{{ $cost }}" name="costs[{{ $cost }}][amount]" value="{{ $mine ? Display::number(old('costs.'.$cost.'.amount')) : '' }}" inputmode="decimal" autocomplete="off" placeholder="৳" @class(['input text-right', 'input-error' => $wrong !== ''])>
            <input type="text" name="costs[{{ $cost }}][note]" value="{{ $mine ? old('costs.'.$cost.'.note') : '' }}" maxlength="120" aria-label="{{ __('trips.costs.'.$cost) }}: {{ __('trips.fields.note') }}" placeholder="{{ __('trips.note_hint') }}" class="input col-span-2 sm:col-span-1">
            @if ($wrong !== '')<p class="error col-span-2 sm:col-span-3">{{ $wrong }}</p>@endif
        </li>
    @endforeach
</ul>
