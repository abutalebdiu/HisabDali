{{-- M43.04 One trip; at the door the clothes are ticked and the money is noted here. Needs what LaundryTripController::show gives. Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\LaundryTrips\Support\TripMoney; use App\Modules\LaundryWork\Support\WorkSteps; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $ticked = is_array(old('pieces')) ? old('pieces') : $pieces->where('state', 'done')->map(fn ($p) => (string) $p->getKey())->all();
    $canBack = $may && (in_array($trip->state, ['on_way', 'not_home'], true) || ($trip->state === 'done' && $trip->received_paisa === 0 && $trip->settled_at === null && ! ($trip->isFetch() && $trip->order_id !== null)));
@endphp
<x-layouts.panel :title="$trip->number()">
    <a href="{{ route('panel.laundry_trips.index', $trip->dayText() === $today ? [] : ['day' => $trip->dayText()]) }}" class="btn-link !px-0">← {{ __('laundry_trips.back') }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $trip->number() }}</h1>
    <p class="mb-3 text-gray-700">{{ LaundryWords::day($trip->day) }} · {{ $trip->worker_name ?? __('laundry_trips.nobody') }}</p>
    @foreach (['trip', 'day', 'work', 'pieces', 'reason', 'order'] as $field)@error($field)<div class="alert-error mb-4" role="alert">{{ $message }}</div>@enderror @endforeach
    <section class="card mb-4 max-w-2xl">
        <div class="flex items-start justify-between gap-3"><div class="min-w-0">@include('laundry_trips::partials.head')</div>@include('laundry_trips::partials.state')</div>
        @if ($trip->cleared_at)<p class="mt-1 text-sm text-gray-600">{{ __('laundry_trips.show.cleared') }}</p>@elseif (! $sees)<p class="mt-1 text-sm text-gray-600">{{ __('laundry_trips.show.address_that_day') }}</p>@endif
        @if ($trip->fee_paisa > 0)<p class="mt-1 text-sm text-gray-700">{{ __('laundry_trips.show.fee', ['sum' => Money::show($trip->fee_paisa)]) }}</p>@endif
        @if ($trip->done_at)<p class="mt-1 text-sm text-gray-700">{{ __('laundry_trips.show.done', ['time' => LaundryWords::day($trip->done_at->setTimezone('Asia/Dhaka')).', '.LaundryWords::time($trip->done_at)]) }}@if ($trip->person) · {{ __('laundry_work.history.took', ['name' => $trip->person]) }}@endif</p>@endif
        @if ($trip->cancel_reason)<p class="mt-1 text-sm text-gray-700">{{ $trip->cancel_reason }}</p>@endif
        @include('laundry_trips::partials.presses', ['to' => 'show'])
        <p class="mt-3 flex flex-wrap gap-3 text-sm">
            @if ($trip->order && Access::allows('service.laundry.order.view'))<a href="{{ route('panel.laundry_work.show', $trip->order) }}" class="btn-link !px-0">{{ __('laundry_work.order', ['n' => $trip->order->number()]) }}</a>@endif
            @if ($may && $trip->isOpen())<a href="{{ route('panel.laundry_trips.edit', $trip) }}" class="btn-link !px-0">{{ __('ui.edit') }}</a>@endif
        </p>
    </section>

    @if ($may && ! $trip->isFetch() && $trip->isOpen() && $trip->order?->state !== 'cancelled')
        <form method="POST" action="{{ route('panel.laundry_trips.step', [$trip, 'brought']) }}" class="card mb-4 max-w-2xl" novalidate>
            @csrf<input type="hidden" name="to" value="show">
            <h2 class="font-semibold">{{ __('laundry_trips.door.title') }}</h2>
            @if ($pieces->isEmpty())
                <p class="mt-1 text-sm text-gray-700">{{ __('laundry_trips.not_ready_yet') }}</p>
            @else
                <ul class="mt-2 divide-y divide-gray-100">@foreach ($pieces as $piece)<li class="flex items-start gap-3 py-2"><input type="checkbox" id="b_{{ $piece->no }}" name="pieces[]" value="{{ $piece->getKey() }}" class="mt-1 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array((string) $piece->getKey(), $ticked, true))><label for="b_{{ $piece->no }}"><span class="font-medium">{{ $piece->tagText() }}</span> {{ $piece->line?->label() ?? $piece->garment?->label() }}@if ($piece->state !== 'done')<span class="block text-xs text-amber-900">{{ WorkSteps::where($piece) }}</span>@endif</label></li>@endforeach</ul>
                <div class="mt-3 grid gap-3 sm:grid-cols-2"><x-form.text name="person" :label="__('laundry_trips.fields.person')" maxlength="100" autocomplete="off" /><x-form.number name="taken" :label="__('laundry_trips.fields.taken')" :help="__('laundry_trips.door.taken_help')" /></div>
                <button type="submit" class="btn-primary mt-3 w-full sm:w-auto">{{ __('laundry_trips.press.brought') }}</button>
            @endif
        </form>
    @endif

    @if ($trip->taken_paisa > 0 || $trip->receipts->isNotEmpty())
        <section class="card mb-4 max-w-2xl">
            <h2 class="font-semibold">{{ __('laundry_trips.money.title') }}</h2>
            <dl class="mt-1 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm"><dt class="text-gray-600">{{ __('laundry_trips.money.taken') }}</dt><dd class="text-right tabular-nums">{{ Money::show($trip->taken_paisa) }}</dd><dt class="text-gray-600">{{ __('laundry_trips.money.received') }}</dt><dd class="text-right tabular-nums">{{ Money::show($trip->received_paisa) }}</dd></dl>
            @foreach ($trip->receipts as $receipt)<p class="mt-1 text-xs text-gray-600">{{ Money::show($receipt->amount_paisa) }} · {{ LaundryWords::day($receipt->received_at->setTimezone('Asia/Dhaka')) }}, {{ LaundryWords::time($receipt->received_at) }}@if ($receipt->receiver) · {{ $receipt->receiver->name }}@endif @if ($receipt->voucher && $receipt->voucher->status !== 'posted') · {{ __('laundry_trips.money.voucher_gone') }}@endif</p>@endforeach
            @if (($gap = TripMoney::gap($trip)) !== '')<p class="mt-2 text-sm text-amber-900">{{ $gap }}</p>@endif
            @if ($trip->settle_note)<p class="mt-1 text-sm text-gray-700">{{ __('laundry_trips.money.settled', ['note' => $trip->settle_note]) }}</p>@endif
            @if ($trip->open_money)<p class="help">{{ __('laundry_trips.money.not_in_books') }}@allowed('service.laundry.bill.view') <a href="{{ route('panel.laundry_trips.money', ['open' => $trip->getKey()]) }}#t-{{ $trip->getKey() }}" class="btn-link !px-0">{{ __('laundry_trips.nav.money') }}</a>@endallowed</p>@endif
        </section>
    @endif

    @if ($canBack || ($may && $trip->isOpen()))
        <div class="flex max-w-2xl flex-wrap items-start gap-4">
            @if ($canBack)<form method="POST" action="{{ route('panel.laundry_trips.step', [$trip, 'back']) }}">@csrf<button type="submit" class="btn-link !px-0">{{ __('laundry_trips.press.back') }}</button></form>@endif
            @if ($may && $trip->isOpen())<details><summary class="btn-link cursor-pointer !px-0">{{ __('laundry_trips.press.cancel') }}</summary><form method="POST" action="{{ route('panel.laundry_trips.step', [$trip, 'cancel']) }}" class="mt-2 space-y-2">@csrf<x-form.text name="reason" :label="__('laundry_trips.fields.reason')" maxlength="200" /><button type="submit" class="btn-danger">{{ __('laundry_trips.press.cancel') }}</button></form></details>@endif
        </div>
    @endif
</x-layouts.panel>
