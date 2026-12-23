{{-- M38.05 On the page of a voucher (Vouchers): written later than its day, when it is one of the daily deposit. Needs $voucher. Added by hand (batch 22). --}}
@php
    $late = match ($voucher->voucher_type) {
        'daily_deposit' => \App\Modules\DailyDeposits\Models\DailyDeposit::query()->where('voucher_id', $voucher->id)->with('creator:id,name')->first(),
        'daily_waiver', 'daily_write_off' => \App\Modules\DailyDeposits\Models\DailyLetOff::query()->where('voucher_id', $voucher->id)->with('creator:id,name')->first(),
        'daily_due' => \App\Modules\DailyDeposits\Models\DailyDay::query()->where('due_voucher_id', $voucher->id)->with('changer:id,name')->first(),
        default => null,
    };
@endphp
@if ($late?->late_days > 0)<p class="mb-4">@include('daily_deposits::partials.late', ['days' => $late->late_days, 'at' => $late->hand_at ?? $late->created_at, 'name' => ($late->changer ?? $late->creator)?->name, 'reason' => $late->late_reason])</p>@endif
