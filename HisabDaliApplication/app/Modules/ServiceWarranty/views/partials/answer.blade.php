{{-- M81.13 The provider answers a claim: a day for a free visit, or why not. Needs $claim, $provider (Provider). Added by hand (batch 24). --}}
@php
    use App\Modules\ServiceCatalog\Support\Slots; use App\Modules\ServiceProviders\Support\Availability; use App\Modules\ServiceWarranty\Support\WarrantyRules;
    $free = $provider === null ? null : Availability::next($provider); $most = now('Asia/Dhaka')->addDays(WarrantyRules::get('visit_within_days'))->toDateString();
    if ($free !== null && $free['day'] > $most) { $free = null; }
@endphp
<form method="POST" action="{{ route('panel.service_warranty.accept', $claim->getKey()) }}" class="mt-4 max-w-sm space-y-3" novalidate>
    @csrf
    <p class="text-sm text-gray-600">{{ __('service_warranty.panel.free_note') }}</p>
    <div><label for="visit_day" class="label">{{ __('service_warranty.panel.day') }}</label><input type="date" id="visit_day" name="visit_day" value="{{ old('visit_day', $free['day'] ?? '') }}" min="{{ Availability::firstDay() }}" max="{{ $most }}" class="input h-12">@error('visit_day')<p class="error">{{ $message }}</p>@enderror</div>
    <x-form.select name="visit_slot" class="h-12" :label="__('service_warranty.panel.slot')" :value="$free['slot'] ?? null" required :options="collect(Slots::all())->mapWithKeys(fn ($s) => [$s => Slots::label($s)])" />
    <button type="submit" class="btn-primary h-14 w-full text-lg sm:w-auto sm:px-10">{{ __('service_warranty.panel.accept') }}</button>
</form>
@if ($claim->state === 'asked')
    <details class="mt-4" @if ($errors->hasAny(['refuse_reason', 'refuse_words'])) open @endif>
        <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('service_warranty.panel.refuse') }}</summary>
        <form method="POST" action="{{ route('panel.service_warranty.refuse', $claim->getKey()) }}" class="mt-2 max-w-sm space-y-3" novalidate>
            @csrf
            <p class="text-sm text-gray-600">{{ __('service_warranty.panel.refuse_note') }}</p>
            <x-form.select name="refuse_reason" class="h-12" :label="__('service_warranty.panel.reason')" required :options="collect(WarrantyRules::REFUSE)->mapWithKeys(fn ($r) => [$r => __('service_warranty.reasons.'.$r)])" />
            <x-form.textarea name="refuse_words" :label="__('service_warranty.panel.words')" minlength="5" maxlength="300" required />
            <button type="submit" class="btn-danger h-12">{{ __('service_warranty.panel.refuse') }}</button>
        </form>
    </details>
@endif
