{{-- M85.05 One sale: rows, money, receipt, text to send, taking it back. Needs $sale, $due, $message, $mayUndo. Added by hand (batch 47). --}}
@php use App\Modules\Hatchery\Support\HatchWords; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $v = $sale->voucher; @endphp
<x-layouts.panel :title="__('hatchery.sales')">
    <a href="{{ route('panel.hatchery.sales.index') }}" class="btn-link !px-0">← {{ __('hatchery.sales') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $sale->party?->name ?? __('hatchery.walk_in') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ Display::date($sale->day) }} · {{ Display::digits((string) $v?->number) }}</p>
    @if ($sale->isUndone())<p class="card mb-4 max-w-3xl text-sm text-red-700" role="status">{{ __('hatchery.why_undone', ['reason' => $sale->undo_reason]) }}</p>@endif
    <section class="card mb-4 max-w-3xl text-sm"><ul class="divide-y divide-gray-100">
        @foreach ($sale->lines as $l)<li class="flex justify-between gap-3 py-2"><span><a class="btn-link !px-0" href="{{ route('panel.hatchery.lots.show', $l->hatch_lot_id) }}">{{ HatchWords::lot($l->lot) }}</a><span class="block text-gray-600">{{ HatchWords::said($l) }}, {{ HatchWords::rate($l) }}</span></span><span class="shrink-0 font-semibold">{{ Money::show($l->amount_paisa) }}</span></li>@endforeach
        <li class="flex justify-between gap-3 py-2 text-base font-semibold"><span>{{ __('hatchery.show.total') }}</span><span>{{ Money::show($sale->total_paisa) }}</span></li>
        @if (! $sale->isUndone() && $v)<li class="flex justify-between gap-3 py-2"><span>{{ __('hatchery.show.paid') }}</span><span>{{ Money::show((int) $v->paid_paisa) }}</span></li>@if ($v->duePaisa() > 0)<li class="flex justify-between gap-3 py-2 text-red-700"><span>{{ __('hatchery.show.due') }}</span><span>{{ Money::show($v->duePaisa()) }}</span></li>@endif @endif
        @if ($sale->carriage_paisa > 0)<li class="flex justify-between gap-3 py-2"><span>{{ __('hatchery.show.carriage') }}</span><span>{{ Money::show($sale->carriage_paisa) }}</span></li>@endif
    </ul>@if ($sale->note)<p class="mt-2">{{ $sale->note }}</p>@endif @if ($due > 0)<p class="mt-2 text-gray-600">{{ __('hatchery.show.all_due') }}: {{ Money::show($due) }}</p>@endif</section>
    <p class="mb-4 flex flex-wrap gap-2"><a class="btn-secondary" href="{{ route('panel.hatchery.sales.receipt', $sale) }}">{{ __('hatchery.show.receipt') }}</a>@if (Route::has('panel.vouchers.show') && $v && Access::allows('core.ledger.voucher.view'))<a class="btn-link" href="{{ route('panel.vouchers.show', $v) }}">{{ __('hatchery.show.books') }}</a>@endif</p>
    @if (! $sale->isUndone())<section class="card mb-4 max-w-3xl"><label class="label" for="message">{{ __('hatchery.show.copy') }}</label><textarea id="message" class="input" rows="5" readonly>{{ $message }}</textarea></section>@endif
    @if ($mayUndo)<div class="max-w-3xl">@include('hatchery::partials.undo', ['url' => route('panel.hatchery.sales.undo', $sale), 'id' => 'sale', 'word' => __('hatchery.undo'), 'help' => __('hatchery.help.undo')])</div>@endif
</x-layouts.panel>
