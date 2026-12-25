{{-- M55.06 "দিয়েছি": a part of a tax is paid. Needs $part, $tax, $accounts, $account, $today, $key. Added by hand (batch 34). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $f = fn (string $k) => __('rent_taxes.fields.'.$k); $chosen = old('account_id', $account); @endphp
<x-layouts.panel :title="__('rent_taxes.pay.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rent_taxes.show', $tax) }}" class="btn-link !px-0">← {{ $tax->label() }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rent_taxes.pay.title') }}</h1>
    <p class="mb-4 mt-1 text-sm text-gray-600">{{ $tax->house?->label() }} · {{ $part->label() }}@if ($part->due_on) · {{ Display::date($part->due_on) }}@endif @if ($part->paisa() !== null) · {{ __('rent_taxes.pay.on_paper', ['sum' => Money::show($part->paisa())]) }}@endif</p>
    <form method="POST" action="{{ route('panel.rent_taxes.pay.store', $part) }}" enctype="multipart/form-data" class="card max-w-2xl space-y-5" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <x-form.number name="sum" :label="$f('sum')" :value="$part->paisa() === null ? null : $part->paisa() / 100" :help="__('rent_taxes.pay.sum')" required class="text-2xl" />
        <fieldset><legend class="label">{{ $f('account_id') }}</legend><div class="flex flex-wrap gap-2">@foreach ($accounts as $id => $name)<label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 p-3 text-sm"><input type="radio" name="account_id" value="{{ $id }}" @checked($chosen === (string) $id)> {{ $name }}</label>@endforeach</div>@error('account_id')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
        <x-form.text name="receipt_no" :label="$f('receipt_no')" maxlength="60" />
        <x-form.text name="words" :label="$f('words')" maxlength="300" />
        <div><label class="label" for="photo">{{ $f('photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input">@error('photo')<p class="error">{{ $message }}</p>@enderror</div>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ __('rent_taxes.show.pay') }}</button><a href="{{ route('panel.rent_taxes.show', $tax) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
