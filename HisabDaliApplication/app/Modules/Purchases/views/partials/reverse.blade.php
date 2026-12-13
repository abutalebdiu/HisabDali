{{-- M11 Reverse with a reason (10–250 letters), for a purchase, return or payment. Written by hand (batch 4). --}}
<form method="POST" action="{{ $action }}" class="card space-y-3" onsubmit="return confirm(@js($confirm))">
    @csrf
    <h2 class="font-semibold">{{ __('purchases.reverse') }}</h2>
    <p class="help">{{ __('purchases.help.reverse') }}</p>
    <x-form.textarea name="reason" :label="__('purchases.fields.reason')" :value="old('reason')" minlength="10" maxlength="250" rows="2" required />
    <button type="submit" class="btn-secondary w-full justify-center text-rose-700">{{ __('purchases.reverse') }}</button>
</form>
