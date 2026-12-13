{{--
    M10.06 Credit limit on the sale form (SRS R1 Part 7 §7.2, BR-M10.06-01).
    Included by the Sales module's sale form under "money received". Shows
    MSG-M10.06-01 when the due would go over the buyer's limit; a person
    with core.party.credit_limit.approve (the owner always) then writes why
    (3–200 characters) and saves again, and the sale gets the flag
    over_credit_limit. Written by hand.
--}}
@php
    $mayOverride = \App\Modules\Parties\Support\CreditLimit::mayApprove(\App\Support\Access\CurrentBusiness::get(), (string) auth()->id());
    $asked = $errors->has('override_reason') || filled(old('override_reason'));
@endphp

@if ($asked)
    <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm space-y-2" role="alert">
        @error('override_reason')<p class="font-medium text-amber-900">{{ $message }}</p>@enderror
        @if ($mayOverride)
            <x-form.text name="override_reason" :label="__('parties.credit.override_reason')" :value="old('override_reason')" maxlength="200" :help="__('parties.credit.override_help')" />
        @else
            <p class="text-amber-900">{{ __('parties.credit.take_full_payment') }}</p>
        @endif
    </div>
@endif
