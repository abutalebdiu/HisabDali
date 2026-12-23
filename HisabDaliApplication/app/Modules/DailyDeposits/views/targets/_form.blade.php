{{-- M38.01 Fields of one target. Needs $mode, $amount (paisa or null), $days, $from. Added by hand (batch 21). --}}
@php use App\Modules\DailyDeposits\Controllers\DailyDepositController as Page; use App\Modules\DailyDeposits\Models\DailyDay; use App\Modules\Operations\Support\ScheduleRules; $chosen = \App\Support\TickBox::picked('weekdays', $days); @endphp
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="mode" :label="__('daily_targets.fields.mode')" :options="[DailyDay::FIXED => __('daily_deposits.modes.fixed'), DailyDay::VARIABLE => __('daily_deposits.modes.variable')]" :value="$mode" :help="__('daily_targets.mode_help')" required />
    <x-form.number name="amount" :label="__('daily_targets.fields.amount')" :value="$amount === null ? null : Page::short($amount)" :help="__('daily_targets.amount_help')" />
</div>
<fieldset>
    <legend class="label">{{ __('daily_targets.fields.weekdays') }}</legend>
    {{ \App\Support\TickBox::mark('weekdays') }}
    <div class="flex flex-wrap gap-2">
        @foreach (ScheduleRules::WEEKDAYS as $day)
            <label class="cursor-pointer"><input type="checkbox" name="weekdays[]" value="{{ $day }}" class="peer sr-only" @checked(in_array($day, $chosen, true))><span class="block rounded-lg border border-gray-200 px-3 py-2 text-sm peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-600">{{ __('daily_deposits.week.'.$day) }}</span></label>
        @endforeach
    </div>
    <p class="help">{{ __('daily_targets.weekdays_help') }}</p>
    @error('weekdays')<p class="error">{{ $message }}</p>@enderror
</fieldset>
<x-form.date name="from" :label="__('daily_targets.fields.from')" :value="$from" :help="__('daily_targets.from_help')" required />
