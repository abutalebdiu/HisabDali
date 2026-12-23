{{-- M44.04 One sale of tickets (/panel/air_tickets/{sale}): the journey, each ticket with what happened to it, void, refund, other days, the text for the customer. What the airline takes and what is earned only when $cost. Needs what AirTicketController::show() gives. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $manage = Access::allows('service.travel.ticket.manage'); $min = \App\Modules\Vouchers\Support\VoucherSettings::range('reason')[0]; @endphp
<x-layouts.panel :title="$sale->way()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.air_tickets.index') }}" class="btn-link !px-0">← {{ __('air_tickets.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $sale->way() }}</h1><p class="text-gray-700">{{ $sale->airline->label() }} · {{ __('air_tickets.kinds.'.$sale->kind) }}@if ($sale->pnr) · PNR {{ $sale->pnr }}@endif</p></div>
        <a href="{{ route('panel.air_tickets.print', $sale) }}" class="btn-secondary">{{ __('air_tickets.receipt.print') }}</a>
    </div>
    @include('air_tickets::partials.warnings')

    <section class="card mb-4">
        <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><dt class="text-gray-600">{{ __('air_tickets.one.price') }}</dt><dd class="font-semibold">{{ Money::show($money['price']) }}</dd></div>
            @if ($money['back'] > 0)<div><dt class="text-gray-600">{{ __('air_tickets.one.back') }}</dt><dd>{{ Money::show($money['back']) }}</dd></div>@endif
            <div><dt class="text-gray-600">{{ __('air_tickets.one.due') }}</dt><dd @class(['font-semibold', 'text-amber-800' => $money['due'] > 0])>{{ $money['due'] > 0 ? Money::show($money['due']) : __('air_tickets.one.no_due') }}</dd></div>
            <div><dt class="text-gray-600">{{ __('air_tickets.fields.issued_on') }}</dt><dd>{{ Display::date($sale->issued_on) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('air_tickets.customer') }}</dt><dd>@if ($sale->party)@if (Access::allows('core.party.party.view'))<a href="{{ route('panel.parties.show', $sale->party_id) }}" class="underline">{{ $sale->party->name }}</a>@else{{ $sale->party->name }}@endif @else{{ __('air_tickets.walk_in') }}@endif</dd></div>
            <div><dt class="text-gray-600">{{ __('air_tickets.supplier') }}</dt><dd>@if ($cost)<a href="{{ route('panel.air_tickets.supplier', $sale->supplier_id) }}" class="underline">{{ $sale->supplier->name }}</a>@else{{ $sale->supplier->name }}@endif</dd></div>
            @if ($sale->group)<div><dt class="text-gray-600">{{ __('air_tickets.one.group') }}</dt><dd>{{ $sale->group->label() }}</dd></div>@endif
            @if ($sale->note)<div class="col-span-2"><dt class="text-gray-600">{{ __('air_tickets.fields.note') }}</dt><dd>{{ $sale->note }}</dd></div>@endif
        </dl>
        <p class="mt-3 flex flex-wrap items-center gap-2 text-sm">
            @if ($money['due'] > 0)@allowed('core.sales.collection.create')<a href="{{ route('panel.collections.create', ['party' => $sale->party_id]) }}" class="btn-primary">{{ __('air_tickets.one.take_money') }}</a>@endallowed @endif
            @if ($sale->party?->mobile && Access::allows('core.party.party.view'))<a href="tel:{{ $sale->party->mobile }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('air_tickets.one.call') }}</a>@endif
            <span class="text-xs text-gray-600">{{ __('air_tickets.one.by', ['name' => $sale->creator?->name ?? '—']) }}@if ($cost && $sale->voucher) · <a href="{{ route('panel.vouchers.show', $sale->voucher_id) }}" class="underline">{{ __('air_tickets.one.voucher') }} {{ Display::digits($sale->voucher->number) }}</a>@endif</span>
        </p>
    </section>

    @foreach ($sale->tickets as $ticket)
        @php $s = $sums[(string) $ticket->getKey()]; $events = $ticket->events; $last = $events->whereNull('undone_at')->last(); @endphp
        <section class="card mb-4">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0"><h2 class="font-semibold">{{ $ticket->name }}</h2>
                    <p class="text-sm text-gray-700">@if ($ticket->ticket_number){{ __('air_tickets.receipt.number') }} <span class="font-mono">{{ $ticket->ticket_number }}</span> · @endif{{ $ticket->departs_on ? __('air_tickets.leaves', ['date' => Display::date($ticket->departs_on)]) : __('air_tickets.no_day') }}@if ($ticket->returns_on), {{ __('air_tickets.comes_back', ['date' => Display::date($ticket->returns_on)]) }}@endif</p></div>
                <div class="shrink-0 text-right">@include('air_tickets::partials.state')<p class="mt-1 font-medium tabular-nums">{{ Money::show($s['price']) }}</p></div>
            </div>
            @if ($cost && ! $ticket->isVoid())
                <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 border-t border-gray-100 pt-3 text-sm sm:grid-cols-3">
                    <div class="flex justify-between gap-2"><dt class="text-gray-600">{{ __('air_tickets.one.cost') }}</dt><dd>{{ Money::show($s['cost']) }}</dd></div>
                    @foreach (['airline' => 'airline_back', 'charge' => 'charge', 'own' => 'own'] as $of => $word)@if ($s[$of] > 0)<div class="flex justify-between gap-2"><dt class="text-gray-600">{{ __('air_tickets.one.'.$word) }}</dt><dd>{{ Money::show($s[$of]) }}</dd></div>@endif @endforeach
                    <div class="flex justify-between gap-2 font-medium"><dt>{{ __($s['profit'] < 0 ? 'air_tickets.one.loss' : 'air_tickets.one.profit') }}</dt><dd>{{ Money::show(abs($s['profit'])) }}</dd></div>
                </dl>
                @if ($ticket->fare_paisa !== null)<p class="mt-1 text-xs text-gray-600">{{ __('air_tickets.one.parts', ['fare' => Money::show($ticket->fare_paisa), 'tax' => Money::show((int) $ticket->tax_paisa), 'commission' => Money::show((int) $ticket->commission_paisa)]) }}</p>@endif
            @endif

            @if ($events->isNotEmpty())
                <h3 class="mt-3 text-sm font-medium">{{ __('air_tickets.one.history') }}</h3>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($events as $event)
                        <li @class(['py-2', 'text-gray-500' => $event->undone_at])>{{ Display::date($event->day) }} · {{ __('air_tickets.events.'.$event->kind) }}@if ($event->kind === 'refund') · {{ __('air_tickets.one.refund_line', ['sum' => Money::show($event->customer_paisa)]) }}@elseif ($event->kind === 'change') · {{ $event->price_paisa > 0 ? __('air_tickets.one.change_line', ['sum' => Money::show($event->price_paisa)]) : __('air_tickets.one.free') }}@endif
                            @if ($event->kind === 'change')@foreach (['departs_on', 'returns_on'] as $day)@if (($event->was[$day] ?? null) !== ($event->became[$day] ?? null))<span class="block text-xs text-gray-600">{{ __('air_tickets.fields.'.$day) }}: {{ __('air_tickets.one.became', ['was' => \App\Modules\CoreReports\Support\Fmt::date($event->was[$day] ?? null) ?: '—', 'now' => \App\Modules\CoreReports\Support\Fmt::date($event->became[$day] ?? null) ?: '—']) }}</span>@endif @endforeach @endif
                            <span class="block text-xs text-gray-600">{{ $event->reason }}@if ($event->creator) · {{ $event->creator->name }}@endif @if ($event->undone_at) · {{ __('air_tickets.one.undone') }}@endif</span>
                            @if ($manage && $last?->is($event) && $event->kind !== 'void')
                                <details class="mt-1"><summary class="cursor-pointer text-emerald-800">{{ __('air_tickets.undo.title') }}</summary>
                                    <form method="POST" action="{{ route('panel.air_tickets.undo', $event) }}" class="mt-2 grid gap-2" novalidate>@csrf<p class="text-gray-600">{{ __('air_tickets.undo.help') }}</p>
                                        <x-form.text name="reason" :id="'undo_'.$event->getKey()" :label="__('air_tickets.reason')" maxlength="200" :help="__('air_tickets.reason_help', ['n' => Display::number($min)])" required /><div><button type="submit" class="btn-secondary">{{ __('air_tickets.undo.save') }}</button></div></form>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($manage && ! $ticket->isVoid())
                @php $sameDay = $sale->issued_on->toDateString() === $today; $clean = $ticket->state === 'issued' && $last === null; @endphp
                <div class="mt-3 flex flex-wrap items-start gap-2 border-t border-gray-100 pt-3">
                    @if ($ticket->state !== 'refunded')<a href="{{ route('panel.air_tickets.change', $ticket) }}" class="btn-secondary">{{ __('air_tickets.change.button') }}</a>@endif
                    <a href="{{ route('panel.air_tickets.refund', $ticket) }}" class="btn-secondary">{{ __($ticket->state === 'issued' ? 'air_tickets.refund.button' : 'air_tickets.refund.more') }}</a>
                    @if ($clean)
                        <details class="w-full" @if ($errors->has('mistake')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ __($sameDay ? 'air_tickets.void.title' : 'air_tickets.void.mistake_title') }}</summary>
                            <form method="POST" action="{{ route('panel.air_tickets.void', $ticket) }}" class="mt-2 grid gap-2 text-sm" novalidate>@csrf
                                <p class="text-gray-600">{{ __($sameDay ? 'air_tickets.void.help' : 'air_tickets.void.mistake_help') }}</p>
                                @unless ($sameDay)<label class="flex items-start gap-2"><input type="checkbox" name="mistake" value="1" class="mt-1 size-4">{{ __('air_tickets.void.mistake') }}</label>@error('mistake')<p class="error">{{ $message }}</p>@enderror @endunless
                                <x-form.text name="reason" :id="'void_'.$ticket->getKey()" :label="__('air_tickets.reason')" maxlength="200" :help="__('air_tickets.reason_help', ['n' => Display::number($min)])" required />
                                <div><button type="submit" class="btn-danger">{{ __($sameDay ? 'air_tickets.void.save' : 'air_tickets.void.mistake_save') }}</button></div>
                            </form>
                        </details>
                    @endif
                </div>
            @endif
        </section>
    @endforeach

    <section class="card mb-4">
        <h2 class="font-semibold">{{ __('air_tickets.receipt.text') }}</h2><p class="mb-2 text-sm text-gray-600">{{ __('air_tickets.receipt.text_help') }}</p>
        <textarea id="ticket_text" readonly rows="{{ min(14, substr_count($text, "\n") + 2) }}" class="input text-sm">{{ $text }}</textarea>
        <button type="button" id="ticket_copy" hidden class="btn-secondary mt-2" data-done="{{ __('air_tickets.receipt.copied') }}">{{ __('air_tickets.receipt.copy') }}</button>
        <script>
            (() => { const b = document.getElementById('ticket_copy'), t = document.getElementById('ticket_text'); if (! b || ! navigator.clipboard) return; b.hidden = false; b.addEventListener('click', () => navigator.clipboard.writeText(t.value).then(() => { b.textContent = b.dataset.done; }).catch(() => t.select())); })();
        </script>
    </section>
</x-layouts.panel>
