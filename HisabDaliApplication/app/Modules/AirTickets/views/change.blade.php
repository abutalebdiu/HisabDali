{{-- M44.04 Other days for a ticket (/panel/air_tickets/tickets/{ticket}/change). Needs $ticket, $sale, $accounts, $cash, $key. Added by hand (batch 27). --}}
<x-layouts.panel :title="__('air_tickets.change.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.air_tickets.show', $sale) }}" class="btn-link !px-0">← {{ $sale->way() }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('air_tickets.change.title') }}</h1>
    <p class="mb-3 text-gray-700">{{ $ticket->name }}@if ($ticket->ticket_number) · <span class="font-mono">{{ $ticket->ticket_number }}</span>@endif · {{ $sale->airline->name }}</p>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('air_tickets.change.help') }}</p>
    <form method="POST" action="{{ route('panel.air_tickets.change.store', $ticket) }}" class="max-w-2xl" novalidate>
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        <section class="card mb-4 grid grid-cols-2 gap-3">
            <x-form.date name="departs_on" :label="__('air_tickets.fields.departs_on')" :value="$ticket->departs_on?->toDateString()" />
            <x-form.date name="returns_on" :label="__('air_tickets.fields.returns_on')" :value="$ticket->returns_on?->toDateString()" />
            <x-form.text name="ticket_number" :label="__('air_tickets.fields.ticket_number')" :value="$ticket->ticket_number" maxlength="30" inputmode="numeric" />
        </section>
        <section class="card mb-4 grid grid-cols-2 gap-3">
            <x-form.number name="cost" :label="__('air_tickets.change.cost')" :help="__('air_tickets.change.cost_help')" />
            <x-form.number name="price" :label="__('air_tickets.change.price')" />
            @if ($errors->has('below_ok') || old('below_ok'))
                <div class="col-span-2"><label class="flex items-start gap-2 text-sm"><input type="checkbox" name="below_ok" value="1" class="mt-1 size-4" @checked(old('below_ok'))>{{ __('air_tickets.change.below_ok') }}</label>@error('below_ok')<p class="error">{{ $message }}</p>@enderror</div>
            @endif
        </section>
        <p class="mb-2 text-sm text-gray-600">{{ __('air_tickets.change.money_help') }}</p>
        @include('salon_packages::partials.pay')
        <section class="card mb-4"><x-form.text name="reason" :label="__('air_tickets.reason')" maxlength="200" /></section>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('air_tickets.change.save') }}</button>
    </form>
</x-layouts.panel>
