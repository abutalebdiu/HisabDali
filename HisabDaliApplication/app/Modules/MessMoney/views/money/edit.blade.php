{{-- M54.04 Put right or take back money given or paid back. Needs $voucher, $members, $places, $day, $member, $today, $key. Added by hand (batch 33). --}}
@php use App\Modules\Ledger\Support\Money; $k = $voucher->voucher_type === 'mess_back' ? 'back' : 'give'; $w = fn (string $s) => __('mess_money.'.$k.'.'.$s); @endphp
<x-layouts.panel :title="$w('edit')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('edit') }}</h1>
    <form method="POST" action="{{ route('panel.mess_money.update', $voucher) }}" class="card max-w-2xl space-y-5" novalidate>@csrf @method('PUT')
        <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <x-form.number name="sum" :label="__('mess_money.form.sum')" :value="Money::toTaka((int) $voucher->total_paisa)" required class="text-2xl" />
        <x-form.select name="member" :label="__('mess_money.fields.member')" :value="$member" :options="$members->mapWithKeys(fn ($m) => [$m->getKey() => $m->name()])->all()" required />
        <x-form.select name="account" :label="$w('account')" :value="$voucher->lines->first()?->account_id" :options="$places" required />
        <div class="grid gap-4 sm:grid-cols-2"><x-form.date name="day" :label="__('mess_money.form.day')" :value="$day" :max="$today" required /><x-form.text name="words" :label="__('mess_money.give.words')" :value="$voucher->notes" maxlength="200" /></div>
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.mess_money.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    @include('mess_money::partials.undo', ['to' => route('panel.mess_money.undo', $voucher)])
</x-layouts.panel>
