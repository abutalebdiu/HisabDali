{{-- M63.03 One ticket for who repairs: the thing, the step, who does it, what was found, parts. No customer, no dues; the price of a part only with $price. Needs $ticket, $waits, $price, $names, $options. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $working = in_array($ticket->state, ['planned', 'active'], true); $buy = Route::has('panel.purchases.create') && Access::allows('core.purchase.purchase.create'); $spend = Route::has('panel.expenses.create') && Access::allows('core.ledger.expense.create'); @endphp
<x-layouts.panel :title="__('repairs.one', ['n' => $ticket->number()])">
    <a href="{{ route('panel.repair_work.index') }}" class="btn-link !px-0">← {{ __('repairs.work.title') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('repairs.one', ['n' => $ticket->number()]) }}</h1>
        <p class="text-gray-700">{{ $ticket->due_on ? __('repairs.due_day', ['day' => Display::date($ticket->due_on)]) : __('repairs.no_day') }}</p></div>@include('repairs::partials.state')</div>
    <div class="max-w-3xl space-y-4">
        <section class="card">@include('repairs::partials.thing')@if ($ticket->imei)<p class="text-sm text-gray-700">{{ __('repairs.slip.number') }}: {{ Display::digits($ticket->lastFour()) }}</p>@endif @if ($ticket->notes)<p class="mt-1 whitespace-pre-line text-sm">{{ $ticket->notes }}</p>@endif
            @if ($ticket->isOpen())<div class="mt-3 flex flex-wrap items-center gap-2">@include('repairs::partials.next', ['wait' => $waits])
                @if ($ticket->step !== 'taken')<form method="POST" action="{{ route('panel.repair_work.back', $ticket) }}">@csrf<button type="submit" class="btn-link">{{ __('repairs.next.back') }}</button></form>@endif</div>@endif</section>

        @if ($ticket->isOpen())
            <form method="POST" action="{{ route('panel.repair_work.note', $ticket) }}" class="card" novalidate>@csrf<h2 class="font-semibold">{{ __('repairs.work.note') }}</h2>
                <div class="mt-2"><x-form.text name="worker" :label="__('repairs.fields.worker')" :value="$ticket->worker_name" maxlength="60" list="workers" :help="__('repairs.work.worker_help')" /></div><datalist id="workers">@foreach ($names as $one)<option value="{{ $one }}"></option>@endforeach</datalist>
                <div class="mt-2"><x-form.textarea name="found" :label="__('repairs.fields.found')" :value="$ticket->found" maxlength="500" rows="2" /></div>
                <button type="submit" class="btn-secondary mt-3">{{ __('ui.save') }}</button></form>
        @endif

        @if ($ticket->parts->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('repairs.show.parts') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($ticket->parts as $part)<li class="flex items-center justify-between gap-3 py-2"><span>{{ $part->name }} × {{ $part->qtyText() }}@if ($price && $part->rate_paisa !== null) · {{ Money::show($part->rate_paisa) }}@endif</span>@if ($ticket->isOpen())<form method="POST" action="{{ route('panel.repair_work.part.drop', $part) }}">@csrf @method('DELETE')<button type="submit" class="btn-link">{{ __('repairs.work.drop') }}</button></form>@endif</li>@endforeach</ul><p class="help">{{ __('repairs.show.parts_help') }}</p></section>@endif
        @if ($ticket->isOpen() && ! $ticket->failed() && ! $waits)
            <form method="POST" action="{{ route('panel.repair_work.part', $ticket) }}" class="card" novalidate>@csrf<h2 class="font-semibold">{{ __('repairs.work.parts') }}</h2>
                @error('part')<p class="error">{{ $message }}</p>@enderror
                <div class="mt-2"><x-form.select name="item_id" :label="__('repairs.work.from_stock')" :options="$options" /></div>
                <div class="mt-2"><x-form.text name="name" :label="__('repairs.work.or_words')" maxlength="120" /></div>
                <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="qty" :label="__('repairs.fields.qty')" value="1" :decimals="3" />@if ($price)<x-form.number name="rate" :label="__('repairs.fields.rate')" />@endif</div>
                <button type="submit" class="btn-primary mt-3">{{ __('repairs.work.part_save') }}</button>
                @if ($buy || $spend)<p class="help">{{ __('repairs.work.words_help') }} @if ($buy)<a href="{{ route('panel.purchases.create') }}" class="underline">{{ __('repairs.work.buy') }}</a>@endif @if ($spend)<a href="{{ route('panel.expenses.create') }}" class="underline">{{ __('repairs.work.spend') }}</a>@endif</p>@endif</form>
        @endif
        @if ($working)
            <details class="card" @if ($errors->has('why')) open @endif><summary class="cursor-pointer font-semibold text-rose-700">{{ __('repairs.work.fail') }}</summary><form method="POST" action="{{ route('panel.repair_work.fail', $ticket) }}" class="mt-2" novalidate>@csrf<p class="help">{{ __('repairs.work.fail_help') }}</p><div class="mt-2"><x-form.text name="why" :label="__('repairs.fields.why')" maxlength="200" required /></div><button type="submit" class="btn-secondary mt-3">{{ __('repairs.work.fail') }}</button></form></details>
        @endif
        @include('repairs::partials.moves')
    </div>
</x-layouts.panel>
