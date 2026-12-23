{{-- M44.04 A ticket given back (/panel/air_tickets/tickets/{ticket}/refund): type three sums, see the result line by line, save. Needs what TicketChangeController::refund() gives. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; $walkIn = $sale->party_id === null; @endphp
<x-layouts.panel :title="__('air_tickets.refund.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.air_tickets.show', $sale) }}" class="btn-link !px-0">← {{ $sale->way() }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('air_tickets.refund.title') }}</h1>
    <p class="mb-3 text-gray-700">{{ $ticket->name }}@if ($ticket->ticket_number) · <span class="font-mono">{{ $ticket->ticket_number }}</span>@endif · {{ $sale->airline->name }}</p>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('air_tickets.refund.help') }}</p>
    <dl class="card mb-4 grid max-w-2xl grid-cols-2 gap-3 text-sm">
        <div><dt class="text-gray-600">{{ __('air_tickets.refund.price_paid') }}</dt><dd class="font-semibold">{{ Money::show($now['price']) }}</dd></div>
        @if ($cost)<div><dt class="text-gray-600">{{ __('air_tickets.one.cost') }}</dt><dd class="font-semibold">{{ Money::show($now['cost']) }}</dd></div>@endif
        @if ($now['customer'] > 0)<div><dt class="text-gray-600">{{ __('air_tickets.refund.before') }}</dt><dd>{{ Money::show($now['customer']) }}</dd></div>@endif
    </dl>

    <form method="GET" action="{{ route('panel.air_tickets.refund', $ticket) }}" class="card mb-4 grid max-w-2xl gap-3" novalidate>
        <x-form.number name="airline" :label="__('air_tickets.refund.airline')" :value="$typed['airline'] ?? null" :help="__('air_tickets.refund.airline_help')" />
        <x-form.number name="charge" :label="__('air_tickets.refund.charge')" :value="$typed['charge'] ?? null" :help="__('air_tickets.refund.charge_help')" />
        <x-form.number name="own" :label="__('air_tickets.refund.own')" :value="$typed['own'] ?? null" :help="__('air_tickets.refund.own_help')" />
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="part" value="1" class="mt-1 size-4" @checked(old('part', $typed['part'] ?? false))>{{ __('air_tickets.refund.part') }}</label>
        @if ($refused)<p class="error" role="alert">{{ $refused->userMessage() }}</p>@elseif ($sums === null && $typed !== [] && ! $errors->any())<p class="error" role="alert">{{ __('air_tickets.errors.typed') }}</p>@endif
        <div><button type="submit" class="{{ $sums ? 'btn-secondary' : 'btn-primary' }}">{{ __('air_tickets.refund.look') }}</button></div>
    </form>

    @if ($sums)
        <form method="POST" action="{{ route('panel.air_tickets.refund.store', $ticket) }}" class="card mb-4 max-w-2xl" novalidate>
            @csrf <input type="hidden" name="form_key" value="{{ $key }}">
            @foreach (['airline', 'charge', 'own'] as $of)<input type="hidden" name="{{ $of }}" value="{{ Money::toTaka($sums[$of.'_paisa']) }}">@endforeach
            @if ($typed['part'] ?? false)<input type="hidden" name="part" value="1">@endif
            <h2 class="mb-2 font-semibold">{{ __('air_tickets.refund.sum_title') }}</h2>
            <table class="w-full text-sm">
                <tr><td class="py-1">{{ __('air_tickets.refund.airline') }}</td><td class="text-right tabular-nums">{{ Money::show($sums['airline_paisa']) }}</td></tr>
                @if ($sums['own_paisa'] > 0)<tr><td class="py-1">+ {{ __('air_tickets.refund.own') }}@if ($cost && $sums['earned_back_paisa'] > 0)<span class="block text-xs text-gray-600">{{ __('air_tickets.refund.from_earned') }} {{ Money::show($sums['earned_back_paisa']) }}</span>@endif @if ($cost && $sums['loss_paisa'] > 0)<span class="block text-xs text-gray-600">{{ __('air_tickets.refund.from_loss') }} {{ Money::show($sums['loss_paisa']) }}</span>@endif</td><td class="text-right tabular-nums">{{ Money::show($sums['own_paisa']) }}</td></tr>@endif
                @if ($sums['charge_paisa'] > 0)<tr><td class="py-1">- {{ __('air_tickets.refund.charge') }}</td><td class="text-right tabular-nums">{{ Money::show($sums['charge_paisa']) }}</td></tr>@endif
                <tr class="border-t border-gray-300 text-base font-semibold"><td class="py-2">{{ __('air_tickets.refund.customer') }}</td><td class="text-right tabular-nums">{{ Money::show($sums['customer_paisa']) }}</td></tr>
            </table>
            @if ($sums['customer_paisa'] > 0)
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <x-form.number name="money" :label="__('air_tickets.refund.money')" :value="Money::toTaka($money)" />
                    <x-form.select name="account_id" :label="__('air_tickets.refund.account')" :options="$accounts" :value="$cash" />
                </div>
                <p class="help">{{ $walkIn ? __('air_tickets.refund.walk_in') : __('air_tickets.refund.money_help', ['due' => Money::show($due)]) }}</p>
            @endif
            <div class="mt-3"><x-form.text name="reason" :label="__('air_tickets.reason')" maxlength="200" /></div>
            <button type="submit" class="btn-primary mt-4 w-full sm:w-auto">{{ __('air_tickets.refund.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
