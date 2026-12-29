{{-- M67.02 One batch: what went into it (who may read recipes), what it is worth, taking it back. Needs $batch, $money, $sees, $mayUndo. Added by hand (batch 40). --}}
@php
    use App\Modules\BakeBatches\Support\BakeRunType; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Display;
    $item = $batch->item; $worth = (int) $batch->voucher?->subtotal_paisa; $milli = Num::parse((string) $batch->qty, 3); $en = app()->getLocale() === 'en';
    $in = $sees ? ($batch->voucher?->lines ?? collect())->filter(fn ($l) => data_get($l->meta, 'side') === BakeRunType::OUT) : collect(); $unitNames = \App\Models\Unit::query()->whereIn('id', $in->pluck('unit_id'))->get()->keyBy('id');
@endphp
<x-layouts.panel :title="$item->name">
    <a href="{{ route('panel.bake_batches.index', ['day' => $batch->day->toDateString()]) }}" class="btn-link !px-0">← {{ __('bake_batches.title_day') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $item->name }}: {{ Display::quantity($batch->qty) }} {{ $item->unitSymbol() }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($batch->day), $batch->maker ? __('bake_batches.fields.maker_party_id').': '.$batch->maker->name : null, Display::digits((string) $batch->voucher?->number), $batch->creator ? __('bake_batches.show.by', ['name' => $batch->creator->name]) : null])) }}</p>
    @if (! $batch->isDone())<p class="card mb-4 max-w-3xl text-sm text-red-700" role="status">{{ __('bake_batches.undone_why', ['reason' => $batch->undo_reason]) }}</p>@endif
    @if ($batch->note)<p class="card mb-4 max-w-3xl text-sm text-gray-700">{{ $batch->note }}</p>@endif

    @if ($money)
        <dl class="mb-2 grid max-w-3xl grid-cols-2 gap-2"><div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('bake_batches.show.worth') }}</dt><dd class="font-semibold">{{ Money::show($worth) }}</dd></div><div class="card !p-3"><dt class="text-xs text-gray-600">{{ __($item->baseUnit?->key === 'piece' ? 'bake_batches.show.one' : 'bake_batches.show.one_kg') }}</dt><dd class="font-semibold">{{ Money::show(Num::mulDiv($worth, 1000, $milli)) }}</dd></div></dl>
        <p class="help mb-4 max-w-3xl">{{ __('bake_batches.show.worth_help') }}</p>
    @endif
    @if ($sees)
        <section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('bake_batches.show.in') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($in as $l)@php $u = $unitNames[$l->unit_id] ?? null; @endphp<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $l->item?->name }}</span><span class="shrink-0 text-right"><span class="font-semibold">{{ Display::quantity($l->qty) }} {{ $en ? $u?->name_en : $u?->name_bn }}</span>@if ($money)<span class="block text-gray-600">{{ Money::show((int) $l->amount_paisa) }}</span>@endif</span></li>@endforeach</ul></section>
        @if ($batch->recipe)<p class="mb-4 text-sm"><a class="btn-link !px-0" href="{{ route('panel.bake_recipes.show', $batch->recipe_id) }}">{{ __('bake_batches.show.version', ['n' => Display::number($batch->recipe->version)]) }}</a></p>@endif
    @else<p class="help mb-4 max-w-3xl">{{ __('bake_batches.show.secret') }}</p>
    @endif
    @if ($batch->voucher && $money && $sees && Route::has('panel.vouchers.show') && \App\Support\Access\Access::allows('core.ledger.voucher.view'))<p class="mb-4 text-sm"><a class="btn-link !px-0" href="{{ route('panel.vouchers.show', $batch->voucher_id) }}">{{ __('bake_batches.show.books') }}</a></p>@endif
    @if ($mayUndo)
        <details class="card max-w-3xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium text-red-700">{{ __('bake_batches.undo') }}</summary>
            <form method="POST" action="{{ route('panel.bake_batches.undo', $batch) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('bake_batches.fields.reason')" required maxlength="200" :help="__('bake_batches.undo_help')" /><button type="submit" class="btn-danger">{{ __('bake_batches.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
