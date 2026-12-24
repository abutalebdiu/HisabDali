{{-- M48.02 Sum, rhythm and first day of a subscription. Needs $freq, $amount (taka or null), $from, $fromHelp. Added by hand (batch 30). --}}
@php use App\Modules\RegularDues\Support\DuePlans; $f = fn (string $k) => __('mosque_donations.fields.'.$k); $now = (string) old('freq', $freq); @endphp
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.number name="amount" :label="$f('amount')" :value="$amount" required />
    <div><label for="freq" class="label">{{ $f('freq') }} <span class="text-red-600">*</span></label><select id="freq" name="freq" class="input">@foreach (DuePlans::FREQS as $one)<option value="{{ $one }}" @selected($now === $one)>{{ __('regular_dues.freqs.'.$one) }}</option>@endforeach</select>@error('freq')<p class="error">{{ $message }}</p>@enderror</div>
    <x-form.date name="from" :label="$f('from')" :value="$from" :help="$fromHelp" required />
</div>
