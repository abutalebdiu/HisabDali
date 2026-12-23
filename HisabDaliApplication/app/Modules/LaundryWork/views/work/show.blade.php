{{-- M43.03 One order in the work: its pieces, what was pressed, one step back. Needs $order, $steps, $history, $last, $may, $money. Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\LaundryWork\Support\WorkSteps; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $marks = $order->pieces->whereIn('state', ['missing', 'damaged']);
    $claims = Access::allows('service.laundry.claim.view') && Route::has('panel.laundry_claims.create');
@endphp
<x-layouts.panel :title="__('laundry_work.order', ['n' => $order->number()])">
    <a href="{{ route('panel.laundry_work.index') }}" class="btn-link !px-0">← {{ __('laundry_work.back_to_board') }}</a>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_work.order', ['n' => $order->number()]) }}@if ($order->customer_name) · {{ $order->customer_name }}@endif</h1>
            <p @class(['text-sm', 'text-rose-700' => $order->isLate(), 'text-gray-700' => ! $order->isLate()])>{{ __('laundry_work.due', ['when' => $order->dueText()]) }}@if ($order->express) · {{ __('laundry_work.express') }}@endif</p>
            @if ($order->notes)<p class="text-sm text-gray-600">{{ $order->notes }}</p>@endif
        </div>
        <span class="rounded-full bg-gray-100 px-3 py-1 text-sm font-medium text-gray-800">{{ __('laundry_work.states.'.$order->state) }}</span>
    </div>
    @foreach (['work', 'pieces', 'note', 'what'] as $field)@error($field)<div class="alert-error mb-4" role="alert">{{ $message }}</div>@enderror @endforeach

    <section class="card mb-4">
        @include('laundry_work::partials.progress')
        @if ($money !== null)<p class="mt-1 text-sm text-gray-700">{{ __($money['due'] > 0 ? 'laundry_work.money_due' : 'laundry_work.money_none', ['due' => Money::show($money['due']), 'total' => Money::show($money['total'])]) }}</p>@endif
        @if ($may)<div class="mt-3">@include('laundry_work::partials.buttons', ['to' => 'show'])</div>@endif
        <p class="mt-3 flex flex-wrap gap-3 text-sm">
            @if (Route::has('panel.laundry_orders.show'))<a href="{{ route('panel.laundry_orders.show', $order) }}" class="btn-link !px-0">{{ __('laundry_work.order_page') }}</a>@endif
            @if (Access::allows('service.laundry.trip.manage') && $order->isOpen())<a href="{{ route('panel.laundry_trips.create', ['order' => $order->getKey()]) }}" class="btn-link !px-0">{{ __('laundry_work.bring') }}</a>@endif
            @if ($may && $order->state !== 'ready' && $order->pieces->contains(fn ($p) => ! in_array($p->state, ['given', 'missing'], true)))<a href="{{ route('panel.laundry_work.give', $order) }}" class="btn-link !px-0">{{ __('laundry_work.give.part') }}</a>@endif
        </p>
    </section>

    <form method="POST" action="{{ route('panel.laundry_work.pieces', $order) }}" class="card mb-4">
        @csrf
        <h2 class="font-semibold">{{ __('laundry_work.each.title') }}</h2>
        @if ($may)<p class="text-sm text-gray-600">{{ __('laundry_work.each.help') }}</p>@endif
        <ul class="mt-2 divide-y divide-gray-100">
            @foreach ($order->pieces as $piece)
                <li class="flex items-start gap-3 py-2">
                    @if ($may && $piece->state !== 'given')<input type="checkbox" id="p_{{ $piece->no }}" name="pieces[]" value="{{ $piece->getKey() }}" class="mt-1 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array((string) $piece->getKey(), (array) old('pieces', []), true))>@endif
                    <label for="p_{{ $piece->no }}" class="grow"><span class="font-medium">{{ $piece->tagText() }}</span> {{ $piece->line?->label() ?? $piece->garment?->label() }}@if ($piece->note)<span class="block text-xs text-gray-600">{{ $piece->note }}</span>@endif</label>
                    <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs font-medium', 'bg-amber-100 text-amber-900' => in_array($piece->state, ['missing', 'damaged'], true), 'bg-emerald-100 text-emerald-800' => $piece->state === 'done', 'bg-gray-100 text-gray-700' => ! in_array($piece->state, ['missing', 'damaged', 'done'], true)])>{{ WorkSteps::where($piece) }}</span>
                </li>
            @endforeach
        </ul>
        @if ($may && $order->pieces->contains(fn ($p) => $p->state !== 'given'))
            <div class="mt-3 flex flex-wrap gap-2 border-t border-gray-100 pt-3">
                @foreach ([...$steps, WorkSteps::READY] as $step)<button type="submit" name="what" value="{{ $step }}" class="btn-secondary">{{ __('laundry_work.press.'.$step) }}</button>@endforeach
            </div>
            <details class="mt-3" @if ($errors->has('note') || old('note')) open @endif><summary class="btn-link cursor-pointer !px-0">{{ __('laundry_work.each.trouble') }}</summary>
                <div class="mt-2 max-w-lg"><x-form.text name="note" :label="__('laundry_work.fields.note')" maxlength="200" /></div>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button type="submit" name="what" value="missing" class="btn-secondary">{{ __('laundry_work.press.missing') }}</button>
                    <button type="submit" name="what" value="damaged" class="btn-secondary">{{ __('laundry_work.press.damaged') }}</button>
                    @if ($marks->isNotEmpty())<button type="submit" name="what" value="found" class="btn-secondary">{{ __('laundry_work.press.found') }}</button>@endif
                </div>
            </details>
        @endif
    </form>

    @if ($marks->isNotEmpty())
        <section class="card mb-4">
            <h2 class="font-semibold">{{ __('laundry_work.marked.title') }}</h2>
            <p class="text-sm text-gray-600">{{ __('laundry_work.marked.order_help') }}</p>
            @if ($claims)<ul class="mt-2 text-sm">@foreach ($marks as $piece)<li><a href="{{ route('panel.laundry_claims.create', ['piece' => $piece->getKey()]) }}" class="btn-link !px-0">{{ __('laundry_work.marked.claim', ['tag' => $piece->tagText()]) }}</a></li>@endforeach</ul>@endif
        </section>
    @endif

    <section class="card" aria-labelledby="history">
        <h2 id="history" class="font-semibold">{{ __('laundry_work.history.title') }}</h2>
        @if ($history->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('laundry_work.history.none') }}</p>@endif
        <ol class="mt-1 divide-y divide-gray-100 text-sm">
            @foreach ($history as $move)
                <li class="py-2">
                    <span @class(['font-medium', 'line-through text-gray-500' => $move->undone_at])>{{ $move->label() }}</span>
                    @if ($move->pieces < $order->pieces->count())<span class="text-gray-700">· {{ $move->pieces > 6 ? __('laundry_work.n_pieces', ['n' => Display::number($move->pieces)]) : $move->tags->map(fn ($p) => $p->tagText())->implode(', ') }}</span>@endif
                    <span class="block text-xs text-gray-600">{{ LaundryWords::day($move->made_at->setTimezone('Asia/Dhaka')) }}, {{ LaundryWords::time($move->made_at) }}@if ($move->maker) · {{ $move->maker->name }}@endif @if ($move->person) · {{ __('laundry_work.history.took', ['name' => $move->person]) }}@endif</span>
                    @if ($move->note)<span class="block text-xs text-gray-600">{{ $move->note }}</span>@endif
                    @if ($move->undone_at)<span class="block text-xs text-gray-600">{{ __('laundry_work.history.undone', ['name' => $move->undoer?->name ?? '', 'time' => LaundryWords::time($move->undone_at)]) }}</span>@endif
                    @if ($may && $last !== null && $move->is($last))
                        @if ($move->trip_id !== null)<span class="block text-xs text-gray-600">{{ __('laundry_work.errors.by_trip') }}</span>
                        @else<form method="POST" action="{{ route('panel.laundry_work.undo', $order) }}" class="mt-1">@csrf<input type="hidden" name="move" value="{{ $move->getKey() }}"><button type="submit" class="btn-link !px-0">{{ __('laundry_work.history.undo') }}</button></form>@endif
                    @endif
                </li>
            @endforeach
        </ol>
    </section>
</x-layouts.panel>
