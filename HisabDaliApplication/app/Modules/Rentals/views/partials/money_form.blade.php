{{--
    M39.03 One form for money of a rental, folded until it is wanted; open
    when something in it was refused. Needs $rental, $form (receive, deposit,
    refund), $action (route), $accounts, $today, $amount (paisa to begin with
    or null), $help (or null), $open. Added by hand (batch 24).
--}}
@php $mine = collect($errors->keys())->contains(fn (string $k) => str_starts_with($k, $form.'_')); @endphp
<details id="{{ $form }}" class="card" @if ($open || $mine) open @endif>
    <summary class="cursor-pointer font-semibold">{{ __('rentals.forms.'.$form) }}</summary>
    @if ($help)<p class="mt-1 text-sm text-gray-600">{{ $help }}</p>@endif
    <form method="POST" action="{{ route($action, $rental) }}" class="mt-3 space-y-3" novalidate>
        @csrf <input type="hidden" name="{{ $form }}_key" value="{{ old($form.'_key', (string) Str::uuid()) }}">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.number :name="$form.'_amount'" :label="__('rentals.boxes.amount')" :value="$amount === null ? null : \App\Modules\Rentals\Support\RentalWords::short($amount)" required />
            <x-form.select :name="$form.'_account'" :label="__('rentals.boxes.'.($form === 'refund' ? 'account_out' : 'account'))" :options="$accounts" :value="array_key_first($accounts)" required />
            <x-form.date :name="$form.'_day'" :label="__('rentals.boxes.day')" :value="$today" required />
            <x-form.text :name="$form.'_note'" :label="__('rentals.boxes.note')" maxlength="120" />
        </div>
        @error($form.'_rental')<p class="error">{{ $message }}</p>@enderror @error($form.'_key')<p class="error">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary">{{ __('rentals.buttons.'.$form) }}</button>
    </form>
</details>
