{{-- M68.05 Called off before it goes out: the deposit goes back whole, of the rent what stays and what goes back is typed. Needs $hire, $money, $accounts, $cash, $key. Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $plain = fn (int $p) => rtrim(rtrim(Money::toTaka($p), '0'), '.'); @endphp
<x-layouts.panel :title="__('gear_hires.cancel.title')">
    <a href="{{ route('panel.gear_hires.show', $hire) }}" class="btn-link !px-0">← {{ $hire->customer() }}, {{ Display::digits($hire->code()) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('gear_hires.cancel.title') }}</h1>
    <form method="POST" action="{{ route('panel.gear_hires.cancel.save', $hire) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @if ($money['paid'] > 0)<p>{{ __('gear_hires.cancel.paid', ['sum' => Money::show($money['paid'])]) }}</p>
            <div class="grid grid-cols-2 gap-3"><x-form.number name="back" :label="__('gear_hires.fields.back')" :value="$plain($money['paid'])" /><x-form.number name="keep" :label="__('gear_hires.fields.keep')" /></div><p class="help">{{ __('gear_hires.cancel.back_help') }}</p>@endif
        @if ($money['deposit'] > 0)<p>{{ __('gear_hires.cancel.deposit', ['sum' => Money::show($money['deposit'])]) }}</p>@endif
        @if ($money['paid'] + $money['deposit'] > 0)<x-form.select name="account_id" :label="__('gear_hires.fields.account_from')" :options="$accounts" :value="$cash" />@endif
        <x-form.text name="reason" :label="__('gear_hires.fields.reason')" maxlength="200" required />
        <button type="submit" class="btn-danger">{{ __('gear_hires.cancel.save') }}</button></form>
</x-layouts.panel>
