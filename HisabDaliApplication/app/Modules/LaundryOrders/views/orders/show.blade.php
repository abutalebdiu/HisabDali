{{--
    M43.01 One order. The other parts of the laundry show their piece of it
    here when they have the view: laundry_work::partials.order,
    laundry_trips::partials.order, laundry_claims::partials.order (each gets
    $order and $money). Needs
    $order, $money (Bills::figures). Added by hand (batch 27).
--}}
@php
    use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $mayTake = Access::allows('service.laundry.order.create'); $mayManage = Access::allows('service.laundry.order.manage');
    $row = 'flex justify-between gap-3'; $changeable = $order->isOpen() && ! $order->isBilled();
@endphp
<x-layouts.panel :title="__('laundry_orders.one', ['n' => $order->number()])">
    <a href="{{ route('panel.laundry_orders.index') }}" class="btn-link !px-0">← {{ __('laundry_orders.title') }}</a>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_orders.one', ['n' => $order->number()]) }}@if (filled($order->customer_name)) · {{ $order->customer_name }}@endif</h1>
            <p class="text-gray-700">{{ __('laundry_orders.due_short', ['day' => LaundryWords::day($order->due_on).($order->due_at ? ', '.LaundryWords::time($order->due_at) : '')]) }}</p>
            <p class="text-sm text-gray-600">{{ Display::digits($order->code()) }}</p>
        </div>
        @include('laundry_orders::partials.state')
    </div>
    @if ($order->cancel_reason)<p class="card mb-4 max-w-3xl text-sm">{{ __('laundry_orders.show.cancelled', ['reason' => $order->cancel_reason]) }}</p>@endif

    <div class="max-w-3xl space-y-4">
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.laundry_orders.tags', $order) }}" class="btn-primary">{{ __('laundry_orders.show.tags') }}</a>
            <a href="{{ route('panel.laundry_orders.receipt', $order) }}" class="btn-secondary">{{ __('laundry_orders.show.receipt') }}</a>
            @if ($mayManage && $changeable)<a href="{{ route('panel.laundry_orders.edit', $order) }}" class="btn-secondary">{{ __('laundry_orders.show.change') }}</a>@endif
            @if ($mayTake)<a href="{{ route('panel.laundry_orders.create', ['like' => $order->getKey()]) }}" class="btn-secondary">{{ __('laundry_orders.show.again') }}</a>@endif
        </div>

        @includeIf('laundry_work::partials.order')

        <section class="card !p-0" aria-label="{{ __('laundry_orders.show.clothes') }}"><ul class="divide-y divide-gray-100">
            @foreach ($order->lines as $line)
                <li class="{{ $row }} px-4 py-3"><span><span class="block font-medium">{{ $line->label() }}</span><span class="block text-sm text-gray-700">{{ $line->qtyText() }} × {{ Money::show($line->price_paisa) }}@if ($line->offPaisa() > 0) ({{ __('laundry_orders.show.was', ['price' => Money::show((int) $line->list_paisa)]) }})@endif</span>@if ($line->note)<span class="block text-sm text-amber-900">{{ $line->note }}</span>@endif</span><span class="shrink-0">{{ Money::show($line->amount_paisa) }}</span></li>
            @endforeach
            <li class="space-y-1 px-4 py-3 text-sm">
                @if ($order->express_paisa > 0)<p class="{{ $row }}"><span>{{ __('laundry_orders.figures.express', ['rule' => $order->express_name]) }}</span><span>{{ Money::show($order->express_paisa) }}</span></p>@endif
                @if ($order->carry_paisa > 0)<p class="{{ $row }}"><span>{{ __('laundry_orders.figures.carry') }}</span><span>{{ Money::show($order->carry_paisa) }}</span></p>@endif
                @if ($order->discount_paisa > 0)<p class="{{ $row }}"><span>{{ __('laundry_orders.figures.discount') }}</span><span>- {{ Money::show($order->discount_paisa) }}</span></p>@endif
                @if ($money['vat'] > 0)<p class="{{ $row }}"><span>{{ __('laundry_orders.figures.vat') }}</span><span>{{ Money::show($money['vat']) }}</span></p>@endif
                <p class="{{ $row }} text-base font-semibold"><span>{{ __('laundry_orders.figures.total') }}</span><span>{{ Money::show($money['total']) }}</span></p>
                @if ($money['paid'] > 0)<p class="{{ $row }}"><span>{{ __('laundry_orders.figures.paid') }}</span><span>{{ Money::show($money['paid']) }}</span></p>@endif
                @if ($money['due'] > 0 && $order->state !== 'cancelled')<p class="{{ $row }} font-medium"><span>{{ __('laundry_orders.figures.due') }}</span><span>{{ Money::show($money['due']) }}</span></p>@endif
            </li>
        </ul></section>
        @if ($order->isBilled() && $order->isOpen())<p class="text-sm text-gray-700">{{ __('laundry_orders.show.billed') }}</p>@endif

        @if ($order->isBilled() && Access::allows('service.laundry.bill.view'))<p><a href="{{ route('panel.laundry_bills.show', $order->bill_id) }}" class="btn-secondary">{{ __('laundry_orders.show.bill') }}</a></p>
        @elseif (! $order->isBilled() && $order->state !== 'cancelled' && Access::allowsAll(['service.laundry.bill.view', 'service.laundry.bill.create']))
            <p class="flex flex-wrap gap-2"><a href="{{ route('panel.laundry_bills.create', ['order' => $order->getKey()]) }}" class="btn-secondary">{{ __('laundry_orders.show.make_bill') }}</a>@if ($order->state !== 'delivered')<a href="{{ route('panel.laundry_bills.create', ['order' => $order->getKey(), 'advance' => 1]) }}" class="btn-secondary">{{ __('laundry_orders.show.advance') }}</a>@endif</p>
        @endif
        @includeIf('laundry_trips::partials.order')

        <section class="card"><h2 class="font-semibold">{{ __('laundry_orders.show.pieces') }}</h2>
            @if ($mayTake && $order->isOpen())<p class="help">{{ __('laundry_orders.show.pieces_help') }}</p>
                <form method="POST" action="{{ route('panel.laundry_orders.notes', $order) }}">@csrf @method('PUT')
            @endif
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($order->pieces as $piece)
                    @php $line = $order->lines->firstWhere('id', $piece->line_id); @endphp
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2"><a href="{{ route('panel.laundry_pieces.index', ['q' => $piece->tag]) }}" class="w-20 font-semibold tabular-nums text-emerald-800 underline">{{ $piece->tagText() }}</a><span class="min-w-0 flex-1 text-sm">{{ $line?->label() }} · {{ __('laundry_orders.piece_states.'.$piece->state) }}</span>
                        @if ($mayTake && $order->isOpen())<input type="text" name="notes[{{ $piece->getKey() }}]" value="{{ old('notes.'.$piece->getKey(), $piece->note) }}" maxlength="200" class="input !py-1 text-sm sm:!w-56" placeholder="{{ __('laundry_orders.form.note') }}" aria-label="{{ $piece->tagText() }}: {{ __('laundry_orders.fields.note') }}">
                        @elseif ($piece->note)<span class="w-full text-sm text-amber-900 sm:w-auto">{{ $piece->note }}</span>@endif</li>
                @endforeach
            </ul>
            @error('notes.*')<p class="error">{{ $message }}</p>@enderror
            @if ($mayTake && $order->isOpen())<button type="submit" class="btn-secondary mt-2">{{ __('laundry_orders.show.save_notes') }}</button></form>@endif
        </section>

        @includeIf('laundry_claims::partials.order')

        <section class="card text-sm">
            <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3"><div><dt class="text-gray-600">{{ __('laundry_orders.show.taken') }}</dt><dd class="font-medium">{{ Display::date($order->taken_on) }}, {{ LaundryWords::time($order->taken_at) }}</dd></div>@if ($order->creator)<div><dt class="text-gray-600">{{ __('laundry_orders.show.by') }}</dt><dd class="font-medium">{{ $order->creator->name }}</dd></div>@endif</dl>
            @if ($order->mobile)<p class="mt-2"><a href="tel:{{ $order->mobile }}" class="btn-link !px-0">{{ Display::digits($order->mobile) }}</a>@if ($order->party_id && Access::allows('core.party.party.view')) · <a href="{{ route('panel.parties.show', $order->party_id) }}" class="btn-link">{{ __('laundry_orders.show.customer') }}</a>@endif</p>@endif
            @include('laundry_sms::partials.consent')
            @if ($order->notes)<p class="mt-2 whitespace-pre-line">{{ $order->notes }}</p>@endif
        </section>

        <section class="card"><h2 class="mb-2 font-semibold">{{ __('laundry_orders.show.photos') }}</h2>
            @if ($order->photos->isEmpty())<p class="text-sm text-gray-600">{{ __('laundry_orders.show.no_photos') }}</p>@endif
            <div class="flex flex-wrap gap-3">@foreach ($order->photos as $photo)<figure><a href="{{ route('panel.laundry_orders.photos.show', [$order, $photo]) }}"><img src="{{ route('panel.laundry_orders.photos.show', [$order, $photo]) }}" alt="{{ __('laundry_orders.show.photo', ['n' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-28 w-28 rounded-lg object-cover"></a>
                @if ($mayManage)<form method="POST" action="{{ route('panel.laundry_orders.photos.destroy', [$order, $photo]) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-sm">{{ __('laundry_orders.show.drop_photo') }}</button></form>@endif</figure>@endforeach</div>
            @if ($mayTake && $order->state !== 'cancelled' && $order->photos->count() < (int) \App\Modules\LaundryPrices\Support\LaundrySettings::get('photos'))
                <form method="POST" action="{{ route('panel.laundry_orders.photos.store', $order) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-center gap-2">@csrf<input type="file" name="photos[]" multiple required accept="image/jpeg,image/png,image/webp" class="text-sm" aria-label="{{ __('laundry_orders.show.add_photos') }}"><button type="submit" class="btn-secondary">{{ __('laundry_orders.show.add_photos') }}</button></form>
                @error('photos')<p class="error">{{ $message }}</p>@enderror @error('photos.*')<p class="error">{{ $message }}</p>@enderror
            @endif
        </section>

        @if ($mayManage && $changeable)
            <details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-red-700">{{ __('laundry_orders.show.cancel') }}</summary>
                <form method="POST" action="{{ route('panel.laundry_orders.cancel', $order) }}" class="mt-3 space-y-3">@csrf<p class="text-sm">{{ __('laundry_orders.show.cancel_help') }}</p><x-form.text name="reason" :label="__('laundry_orders.show.reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('laundry_orders.show.cancel') }}</button></form>
            </details>
        @endif
    </div>
</x-layouts.panel>
