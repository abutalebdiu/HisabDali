{{-- M62.03 One order for who sews it: pieces with steps, the trial, who does it, what to sew. No price, no mobile, no dues. Needs $order, $names. Added by hand (batch 37). --}}
@php use App\Support\Access\Access; use App\Support\Display; $see = Access::allows('commerce.tailoring.measure.view'); $open = $order->state !== 'cancelled'; @endphp
<x-layouts.panel :title="__('tailor_orders.one', ['n' => $order->number()])">
    <a href="{{ route('panel.tailor_work.index') }}" class="btn-link !px-0">← {{ __('tailor_work.title') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('tailor_orders.one', ['n' => $order->number()]) }} · {{ $order->name() }}</h1>
        <p class="text-gray-700">{{ __('tailor_orders.due_day', ['day' => Display::date($order->due_on)]) }}@if ($order->trial_on) · {{ __('tailor_orders.trial_day', ['day' => Display::date($order->trial_on)]) }}@endif @if ($order->urgent) · {{ __('tailor_orders.urgent') }}@endif</p></div>@include('tailor_orders::partials.state')</div>
    <div class="max-w-3xl space-y-4">
        @if ($open)
            <form method="POST" action="{{ route('panel.tailor_work.step', $order) }}" class="card">@csrf
                <h2 class="font-semibold">{{ __('tailor_work.pieces') }}</h2>
                <ul class="mt-1 divide-y divide-gray-100">@foreach ($order->pieces as $piece)@include('tailor_work::partials.piece', ['short' => false])@endforeach</ul>
                @error('pieces')<p class="error">{{ $message }}</p>@enderror
                <div class="mt-3 flex flex-wrap items-end gap-2"><button type="submit" class="btn-secondary">{{ __('tailor_work.ticked') }}</button>
                    <div class="min-w-0 flex-1"><label for="worker" class="label">{{ __('tailor_work.worker.name') }}</label><input type="text" id="worker" name="worker" list="workers" maxlength="60" class="input"><datalist id="workers">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist></div>
                    <button type="submit" formaction="{{ route('panel.tailor_work.worker', $order) }}" class="btn-secondary">{{ __('tailor_work.worker.save') }}</button></div>
                <p class="help">{{ __('tailor_work.worker.help') }}</p>
            </form>
            @foreach ($order->pieces as $piece)
                @if (in_array($piece->step, ['trial', 'sew'], true) && $order->trial_on && $piece->tried_at === null)
                    <form method="POST" action="{{ route('panel.tailor_work.trial', $piece) }}" class="card">@csrf<h2 class="font-semibold">{{ __('tailor_work.trial.title', ['tag' => $piece->tagText()]) }}</h2>
                        <label for="what_{{ $piece->no }}" class="label mt-2">{{ __('tailor_work.trial.what') }}</label><input type="text" id="what_{{ $piece->no }}" name="what" maxlength="300" class="input">@error('what')<p class="error">{{ $message }}</p>@enderror
                        <div class="mt-3 flex flex-wrap gap-2"><button type="submit" name="fits" value="1" class="btn-primary">{{ __('tailor_work.trial.fits') }}</button><button type="submit" name="fits" value="0" class="btn-secondary">{{ __('tailor_work.trial.change') }}</button></div></form>
                @endif
            @endforeach
            <section class="card text-sm"><h2 class="font-semibold">{{ __('tailor_work.back.title') }}</h2><p class="help">{{ __('tailor_work.back.help') }}</p><div class="mt-2 flex flex-wrap gap-2">@foreach ($order->pieces->whereNotIn('step', ['new', 'given']) as $piece)<form method="POST" action="{{ route('panel.tailor_work.back', $piece) }}">@csrf<button type="submit" class="btn-secondary">{{ $piece->tagText() }}: {{ __('tailor_work.back.button') }}</button></form>@endforeach</div></section>
        @endif
        <section class="card !p-0"><ul class="divide-y divide-gray-100">@foreach ($order->lines as $line)<li class="px-4 py-3"><p class="font-medium">{{ $line->label() }} · {{ __('tailor_orders.n_pieces', ['n' => Display::number($line->pieces)]) }}</p>
            @if ($line->model)<p class="text-sm">{{ __('tailor_orders.fields.model') }}: {{ $line->model }}</p>@endif
            <p class="text-sm text-gray-700">{{ __('tailor_orders.fields.cloth') }}: {{ __('tailor_orders.cloth.'.$line->cloth) }}@if ($line->cloth_words) · {{ $line->cloth_words }}@endif</p>
            @if ($line->figures === null)<p class="text-sm text-amber-900">{{ __('tailor_orders.show.no_figures') }}</p>@elseif ($see)@include('tailor_measures::partials.figures', ['set' => $line->figures])@else<p class="text-sm text-gray-600">{{ __('tailor_work.figures_hidden') }}</p>@endif</li>@endforeach</ul></section>
        @if ($see && $order->lines->contains(fn ($l) => $l->figures !== null))<a href="{{ route('panel.tailor_work.slip', $order) }}" class="btn-secondary">{{ __('tailor_work.slip.button') }}</a>@endif
        @if ($order->notes)<p class="card whitespace-pre-line text-sm">{{ $order->notes }}</p>@endif
    </div>
</x-layouts.panel>
