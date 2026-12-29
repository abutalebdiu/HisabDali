{{-- M68.03 A booking is called off: what the rules of that day say, what is kept and what goes back. Needs $booking, $money, $rule, $kept (null = no rule), $daysLeft, $accounts, $cash, $key. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $plain = fn (int $p) => rtrim(rtrim(Money::toTaka($p), '0'), '.'); $paid = $money['paid']; @endphp
<x-layouts.panel :title="__('event_money.cancel.title')">
    <a href="{{ route('panel.event_bookings.show', $booking) }}" class="btn-link !px-0">← {{ $booking->title }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('event_money.cancel.title') }}: {{ $booking->title }}</h1>
    <form method="POST" action="{{ route('panel.event_money.cancel.save', $booking) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        <p>{{ $daysLeft >= 0 ? __('event_money.cancel.left_days', ['n' => Display::number($daysLeft)]) : __('event_money.cancel.gone_days') }} {{ __('event_money.cancel.paid', ['sum' => Money::show($paid)]) }}</p>
        @if ($paid > 0)
            <p class="text-sm">{{ $kept === null ? __('event_money.cancel.no_rule') : __('event_money.cancel.rule', ['days' => Display::number($rule['days']), 'n' => Display::number(rtrim(rtrim(number_format((float) $rule['percent'], 2, '.', ''), '0'), '.')), 'keep' => Money::show($kept), 'back' => Money::show($paid - $kept)]) }}</p>
            <x-form.number name="keep" :label="__('event_money.fields.keep')" :value="$kept === null ? null : $plain($kept)" />
            @if ($kept !== null)<x-form.text name="why" :label="__('event_money.fields.why')" maxlength="200" />@endif
            <div class="grid grid-cols-2 gap-3"><x-form.number name="back" :label="__('event_money.fields.back')" :value="$kept === null ? null : $plain($paid - $kept)" /><x-form.select name="account_id" :label="__('event_money.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            <p class="help">{{ __('event_money.cancel.back_help') }}</p>
        @endif
        <x-form.text name="reason" :label="__('event_money.fields.reason')" maxlength="200" required />
        <p class="help">{{ __('event_money.cancel.costs') }}</p>
        <button type="submit" class="btn-danger">{{ __('event_money.cancel.save') }}</button></form>
</x-layouts.panel>
