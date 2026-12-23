{{-- M33.05 A period that was written, asset by asset. Needs $run. Added by hand (batch 25). --}}
@php use App\Modules\Depreciation\Support\Runs; use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Access\Access; use App\Support\Display; $label = Runs::label($run->period_kind, $run->starts_on->toDateString(), $run->ends_on->toDateString()); @endphp
<x-layouts.panel :title="__('depreciation.runs.title', ['period' => $label])">
    <a href="{{ route('panel.depreciation.runs.index') }}" class="btn-link !px-0">← {{ __('depreciation.nav.runs') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('depreciation.runs.title', ['period' => $label]) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ Display::date($run->ends_on) }}@if ($run->creator) · {{ $run->creator->name }}@endif @if ($run->voucher && VoucherAccess::canView('depreciation')) · <a href="{{ route('panel.vouchers.show', $run->voucher) }}" class="btn-link !px-0">{{ __('depreciation.show.voucher', ['number' => $run->voucher->number]) }}</a>@endif</p>
    @if ($run->isUndone())<p class="card mb-3 text-sm text-red-700" role="status">{{ __('depreciation.runs.undone_on', ['date' => Display::date($run->undone_at->setTimezone('Asia/Dhaka')), 'reason' => $run->voucher?->reversal_reason ?? '']) }}</p>@endif
    <ul class="card divide-y divide-gray-100 !p-0 text-sm">
        @foreach ($run->lines->sortBy(fn ($l) => $l->asset->code, SORT_NATURAL) as $line)<li class="flex justify-between gap-3 px-3 py-2"><a href="{{ route('panel.depreciation.books.show', $line->asset_book_id) }}" class="min-w-0 hover:underline">{{ $line->asset->label() }}</a><span class="whitespace-nowrap">{{ Money::show($line->amount_paisa) }}</span></li>@endforeach
        <li class="flex justify-between gap-3 px-3 py-2 font-semibold"><span>{{ __('depreciation.register.total') }}</span><span @class(['line-through' => $run->isUndone()])>{{ Money::show($run->total_paisa) }}</span></li>
    </ul>
    @if (! $run->isUndone() && Access::allows('core.asset.depreciation.post'))@include('depreciation::partials.undo', ['url' => route('panel.depreciation.runs.undo', $run), 'label' => __('depreciation.runs.undo'), 'help' => __('depreciation.runs.undo_help')])@endif
</x-layouts.panel>
