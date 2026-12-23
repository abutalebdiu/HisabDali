{{-- M40.02 One fill: what, how it was paid, where its cost is, how far the round went, taking it back. Needs $fill, $name, $about, $round, $mayUndo, $for (trip in words), $lines (expenses it can name). Added by hand (batch 25). --}}
@php
    use App\Modules\FuelLogs\Models\FuelFill; use App\Modules\FuelLogs\Support\FuelSettings; use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherAccess; use App\Modules\Vouchers\Support\VoucherSettings; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $kind = __('fuel_logs.kinds.'.$fill->kind); $voucher = $fill->voucher;
    $rows = array_filter([
        'qty' => FuelSettings::qty($fill->qty, $fill->kind).' · '.__($fill->is_full ? 'fuel_logs.full' : 'fuel_logs.part'), 'rate' => $fill->rate_paisa > 0 ? Money::show($fill->rate_paisa) : null, 'amount' => $fill->amount_paisa > 0 ? Money::show($fill->amount_paisa) : __('fuel_logs.sum_unknown'),
        'value' => $fill->value !== null ? __('fuel_logs.km', ['km' => Display::quantity($fill->value)]) : __('fuel_logs.fields.meter_broken'), 'driver_id' => $fill->driver?->displayName(), 'operation_id' => $for, 'pump_name' => $fill->pump(), 'item_id' => $fill->item?->name, 'note' => $fill->note,
    ]);
@endphp
<x-layouts.panel :title="$name">
    <a href="{{ route('panel.fuel_logs.vehicle', $fill->asset) }}" class="btn-link !px-0">← {{ $name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $kind }} {{ FuelSettings::qty($fill->qty, $fill->kind) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($fill->filled_on).' '.Display::digits($fill->filled_at->setTimezone('Asia/Dhaka')->format('H:i')), $fill->creator ? __('fuel_logs.by', ['name' => $fill->creator->name]) : null])) }}</p>
    @if ($fill->isUndone())<p class="card mb-4 text-sm text-red-700" role="status">{{ __('fuel_logs.undone', ['day' => Display::date($fill->undone_at->setTimezone('Asia/Dhaka')), 'name' => $fill->undoer?->name ?? '', 'reason' => $fill->undo_reason]) }}</p>@endif
    @if ($about !== [])
        <section class="card mb-4 max-w-2xl border-amber-200 bg-amber-50 text-sm text-amber-900" aria-labelledby="about-title">
            <h2 id="about-title" class="font-semibold">{{ __('fuel_logs.compare') }}</h2>
            <ul class="mt-1 space-y-1">@foreach ($about as $w)<li>{{ $w['words'] }}</li>@endforeach</ul>
            <p class="mt-2 text-xs">{{ __('fuel_logs.watch_note') }}</p>
            @if ($fill->checked_at)<p class="mt-2 text-xs font-medium">{{ __('fuel_logs.checked_by', ['name' => $fill->checker?->name ?? '', 'day' => Display::date($fill->checked_at->setTimezone('Asia/Dhaka'))]) }}</p>
            @elseif (Access::allows('transport.fleet.fuel.manage'))<form method="POST" action="{{ route('panel.fuel_logs.checked', $fill) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary !py-1.5">{{ __('fuel_logs.check') }}</button></form>@endif
        </section>
    @endif
    <section class="card mb-4 max-w-2xl" aria-label="{{ $kind }}">
        <dl class="divide-y divide-gray-100 text-sm">@foreach ($rows as $key => $value)<div class="flex justify-between gap-3 py-2"><dt class="text-gray-600">{{ __('fuel_logs.fields.'.$key) }}</dt><dd class="text-right font-medium">{{ $value }}</dd></div>@endforeach</dl>
        @if ($round)<p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ __('fuel_logs.round_said', ['from' => Display::date(Carbon::parse($round['from'])), 'km' => Display::quantity($round['km']), 'qty' => FuelSettings::qty($round['qty'], $round['tank'])]) }} <strong>{{ $round['mixed'] ? __('fuel_logs.mixed') : FuelSettings::per($round['per'], $round['tank']) }}</strong></p>@endif
        <p class="mt-2 flex flex-wrap gap-x-4 text-sm">@if ($fill->document && Access::allows('core.document.document.view'))<a href="{{ route('panel.documents.show', $fill->document) }}" class="btn-link !px-0">{{ __('fuel_logs.bill') }}</a>@endif</p>
    </section>

    <section class="card mb-4 max-w-2xl" aria-labelledby="cost-title">
        <h2 id="cost-title" class="font-semibold">{{ __('fuel_logs.parts.cost') }}</h2>
        <p class="mt-1 text-sm">{{ __('fuel_logs.paid.'.$fill->paid_by) }}</p>
        @if ($fill->isInBooks())<p class="mt-1 text-sm text-emerald-800">{{ __('fuel_logs.in_books') }} @if (VoucherAccess::canView($voucher->voucher_type))<a href="{{ route('panel.vouchers.show', $voucher) }}" class="underline">{{ $voucher->number }}</a>@else{{ $voucher->number }}@endif</p>
            @if ($fill->voucher_own && $voucher->duePaisa() > 0)<p class="mt-1 text-sm text-amber-800">{{ __('fuel_logs.owed_with', ['amount' => Money::show($voucher->duePaisa())]) }}</p>@endif
        @elseif (! $fill->isUndone())
            <p class="mt-1 text-sm text-amber-800">{{ __($fill->voucher_id !== null ? 'fuel_logs.cost_gone' : 'fuel_logs.cost_none.'.$fill->paid_by) }}</p>
            @if ($lines->isNotEmpty())
                <form method="POST" action="{{ route('panel.fuel_logs.link', $fill) }}" class="mt-3 space-y-2" novalidate>@csrf
                    <x-form.select name="voucher_line_id" :label="__('fuel_logs.link_label')" :options="$lines->mapWithKeys(fn ($l) => [$l->id => Display::date(Carbon::parse($l->day)).' · '.($l->said !== '' ? $l->said : $l->heading).' · '.Money::show($l->left).' · '.$l->number])" />
                    <button type="submit" class="btn-secondary">{{ __('fuel_logs.link') }}</button>
                </form>
            @endif
        @endif
    </section>

    @if ($mayUndo)
        <details class="card max-w-2xl" @if ($errors->has('reason') || session('error')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('fuel_logs.undo') }}</summary>
            <form method="POST" action="{{ route('panel.fuel_logs.undo', $fill) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.textarea name="reason" :label="__('fuel_logs.fields.reason')" required minlength="{{ VoucherSettings::range('reason')[0] }}" maxlength="200" :help="__($fill->voucher_own || ! $fill->isInBooks() ? 'fuel_logs.help.undo' : 'fuel_logs.help.undo_linked')" />
                <button type="submit" class="btn-danger">{{ __('fuel_logs.undo') }}</button>
            </form>
        </details>
    @endif
</x-layouts.panel>
