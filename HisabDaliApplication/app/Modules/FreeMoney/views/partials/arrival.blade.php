{{-- M47.03 What came: day, taka, fee in taka, tax, the bank's paper. Needs $today, $foreign, $money (false for another wallet). Added by hand (batch 29). --}}
<div class="grid gap-3 sm:grid-cols-2">
    <x-form.date name="came_on" :label="__('free_money.fields.came_on')" :value="$today" :max="$today" required />
    @if ($money)
        <x-form.number name="got" :label="__('free_money.fields.got')" :help="__('free_money.withdraw.got_help')" class="text-lg" />
        <x-form.number name="fee_taka" :label="__('free_money.fields.fee_taka')" />
        @if ($foreign)
            <x-form.number name="tax" :label="__('free_money.fields.tax')" :help="__('free_money.withdraw.tax_help')" />
            <x-form.text name="certificate_no" :label="__('free_money.fields.certificate_no')" maxlength="80" />
            <label class="flex items-center gap-2 self-end py-2"><input type="checkbox" name="paper" value="1" class="size-5" @checked(old('paper'))>{{ __('free_money.withdraw.paper') }}</label>
        @endif
    @endif
</div>
@error('sure')<div class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-3"><p class="text-sm text-amber-900" role="alert">{{ $message }}</p><label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="sure" value="1" class="size-5">{{ __('free_money.withdraw.sure') }}</label></div>@enderror
