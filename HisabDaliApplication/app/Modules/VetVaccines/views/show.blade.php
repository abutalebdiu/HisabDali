{{-- M78.03 One vaccine: given or its day waits. Needs $row, $with (given in the same press), $sold (voucher_id, number or null), $next, $today. Added by hand (batch 45). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('health.vet.vaccine.record'); @endphp
<x-layouts.panel :title="$row->name">
    <a href="{{ route('panel.vet_vaccines.index') }}" class="btn-link !px-0">← {{ __('vet_vaccines.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $row->name }}</h1>
    <section class="card max-w-2xl space-y-2 text-sm">
        <p class="text-base font-medium">@if (Access::allows('health.vet.animal.view'))<a href="{{ route('panel.vet_animals.show', $row->animal) }}" class="underline decoration-gray-300">{{ $row->animal->label() }}</a>@else{{ $row->animal->label() }}@endif · {{ $row->animal->party->name }}</p>
        <p>@if ($row->isGiven()){{ __('vet_vaccines.show.given', ['day' => Display::date($row->given_on)]) }}@if ($row->by_name) · {{ $row->by_name }}@endif @else{{ __('vet_vaccines.show.'.$row->state, ['day' => Display::date($row->due_on)]) }}@endif</p>
        @if ($row->count > 1)<p>{{ __('vet_vaccines.show.count', ['n' => Display::number($row->count)]) }}</p>@endif
        @if ($row->lotLabel() !== '')<p>{{ __('vet_vaccines.lot', ['no' => $row->lotLabel()]) }}</p>@endif
        @if ($with->isNotEmpty())<p>{{ __('vet_vaccines.show.with') }} @foreach ($with as $one)<a href="{{ route('panel.vet_vaccines.show', $one) }}" class="underline decoration-gray-300">{{ $one->animal->label() }}</a>@if (! $loop->last), @endif @endforeach</p>@endif
        @if ($row->note)<p class="text-gray-700">{{ $row->note }}</p>@endif
        @if ($next)<p class="rounded-lg bg-emerald-50 px-3 py-2 text-emerald-900">{{ __('vet_vaccines.show.next') }} <a href="{{ route('panel.vet_vaccines.show', $next) }}" class="font-medium underline">{{ Display::date($next->due_on ?? $next->given_on) }}</a></p>
        @elseif ($row->isGiven())<p class="text-gray-600">{{ __('vet_vaccines.show.no_next') }}</p>@endif
        @if ($sold)<p>{{ __('vet_vaccines.show.sold') }} @if (Access::allows('core.sales.sale.view'))<a href="{{ route('panel.sales.show', $sold['voucher_id']) }}" class="underline">{{ Display::digits($sold['number']) }}</a>@else{{ Display::digits($sold['number']) }}@endif</p>
        @elseif ($row->isGiven() && $row->item)<p class="text-amber-900">{{ __('vet_vaccines.show.not_sold') }}</p>@endif
    </section>
    <div class="mt-4 flex max-w-2xl flex-wrap items-center gap-2">
        @if ($may && $row->state === 'planned')<a href="{{ route('panel.vet_vaccines.create', ['planned' => $row->id]) }}" class="btn-primary">{{ __('vet_vaccines.list.give') }}</a>@endif
        @if ($may && $row->isGiven() && $row->item && ! $sold && Access::allows('core.sales.sale.create'))<a href="{{ route('panel.vet_vaccines.sell', $row) }}" class="btn-primary">{{ __('vet_vaccines.sell.button') }}</a>@endif
        <a href="{{ route('panel.vet_vaccines.card', $row->animal) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('vet_vaccines.card.button') }}</a>
        @if ($may && $row->state === 'planned')<form method="POST" action="{{ route('panel.vet_vaccines.drop', $row) }}">@csrf<button type="submit" class="btn-link text-gray-600">{{ __('vet_vaccines.show.drop') }}</button></form>@endif
        @if ($may && $row->state === 'dropped')<form method="POST" action="{{ route('panel.vet_vaccines.restore', $row) }}">@csrf<button type="submit" class="btn-secondary">{{ __('vet_vaccines.show.restore') }}</button></form>@endif
        @if ($may && $row->isGiven() && ! $sold)<form method="POST" action="{{ route('panel.vet_vaccines.undo', $row) }}">@csrf @method('DELETE')<button type="submit" class="btn-link text-rose-700">{{ __('vet_vaccines.show.undo') }}</button></form>@endif
    </div>
    @if ($may && $row->state === 'planned')
        <form method="POST" action="{{ route('panel.vet_vaccines.move', $row) }}" class="card mt-4 flex max-w-2xl flex-wrap items-end gap-3" novalidate>@csrf<x-form.date name="due_on" :label="__('vet_vaccines.show.move')" :value="$row->due_on->toDateString()" :min="$today" /><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form>
    @endif
</x-layouts.panel>
