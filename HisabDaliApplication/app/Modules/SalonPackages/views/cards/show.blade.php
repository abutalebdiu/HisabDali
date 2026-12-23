{{-- M42.03 One membership card: valid till when, what was paid, renewing, cancelling. Needs $card, $events, $most, $due, $accounts, $cash. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $undo = $events->first(fn ($e) => $e->undone_at === null && $e->kind === 'cancelled'); $standing = $card->standing(); $now = $card->termOn();
@endphp
<x-layouts.panel :title="__('salon_packages.cards.member')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_packages.cards.index') }}" class="btn-link !px-0">← {{ __('salon_packages.cards.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold tabular-nums sm:text-2xl">{{ Display::digits($card->number) }}</h1><p class="text-gray-700">{{ $card->party->name }}</p></div>
        @if ($card->state === 'open')<div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.salon_packages.cards.print', $card) }}" class="btn-secondary">{{ __('salon_packages.cards.print_card') }}</a>
            @allowed('service.salon.package.sell')<a href="{{ route('panel.salon_packages.sell', array_filter(['party' => $card->party_id, 'plan' => $card->terms->last()?->plan_id])) }}" class="btn-primary">{{ __('salon_packages.renew') }}</a>@endallowed
        </div>@endif
    </div>
    <section class="card mb-4">
        <p><span class="font-semibold">{{ __('salon_packages.states.'.$standing) }}</span>@if ($card->endsOn() && $standing !== 'cancelled'), {{ __('salon_packages.cards.till', ['date' => Display::date($card->endsOn())]) }}@endif</p>
        @if ($now)<p class="text-sm text-gray-700">{{ __('salon_packages.off', ['services' => Display::number($now->services_bp / 100), 'goods' => Display::number($now->goods_bp / 100)]) }}</p>@endif
    </section>
    <section class="card mb-4">
        <h2 class="font-semibold">{{ __('salon_packages.cards.terms') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($card->terms->reverse() as $term)
                <li class="flex justify-between gap-3 py-2"><span>{{ $term->label() }}<span class="block text-xs text-gray-600">{{ __('salon_packages.cards.from_to', ['from' => Display::date($term->starts_on), 'to' => Display::date($term->ends_on)]) }}@if ($term->state !== 'running') · {{ __('salon_packages.states.'.$term->state) }}@endif @if ($term->creator) · {{ $term->creator->name }}@endif</span></span>
                    <span class="shrink-0 text-right">{{ Money::show($term->price_paisa) }}@allowed('service.salon.package.manage')<a href="{{ route('panel.vouchers.show', $term->voucher_id) }}" class="block text-xs text-emerald-800 underline">{{ Display::digits((string) $term->voucher?->number) }}</a>@endallowed</span></li>
            @endforeach
        </ul>
        <p class="mt-2 text-xs text-gray-600">{{ __('salon_packages.cards.fee_note') }}</p>
    </section>
    @include('salon_packages::partials.events')
    @allowed('service.salon.package.manage')
        @if ($card->state === 'open')
            <details class="card mb-4" @if ($errors->hasAny(['back', 'off_due', 'account_id', 'reason'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('salon_packages.cards.cancel') }}</summary>
                <p class="mt-2 text-sm text-gray-600">{{ __('salon_packages.cards.cancel_help', ['most' => Money::show($most)]) }}</p>
                @include('salon_packages::partials.give_back', ['action' => route('panel.salon_packages.cards.cancel', $card), 'back' => null, 'offDue' => null, 'button' => __('salon_packages.cards.cancel_save')])
            </details>
        @elseif ($undo)
            @include('salon_packages::partials.undo', ['action' => route('panel.salon_packages.cards.undo', $card), 'help' => __('salon_packages.undo.help_card')])
        @endif
    @endallowed
</x-layouts.panel>
