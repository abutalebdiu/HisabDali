{{-- M33.05 An asset that was sold, given up or lost. Needs $gone. Added by hand (batch 25). --}}
@php use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Access\Access; use App\Support\Display; $sold = $gone->kind === 'sold'; @endphp
<x-layouts.panel :title="$gone->asset->name">
    <a href="{{ route('panel.depreciation.books.show', $gone->asset_book_id) }}" class="btn-link !px-0">← {{ $gone->asset->label() }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('depreciation.kinds.'.$gone->kind) }}: {{ $gone->asset->name }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ Display::date($gone->gone_on) }}@if ($gone->party) · {{ $gone->party->name }}@endif @if ($gone->creator) · {{ $gone->creator->name }}@endif @if ($gone->voucher && VoucherAccess::canView('asset_disposal')) · <a href="{{ route('panel.vouchers.show', $gone->voucher) }}" class="btn-link !px-0">{{ __('depreciation.show.voucher', ['number' => $gone->voucher->number]) }}</a>@endif</p>
    @if ($gone->isUndone())<p class="card mb-3 text-sm text-red-700" role="status">{{ __('depreciation.runs.undone_on', ['date' => Display::date($gone->undone_at->setTimezone('Asia/Dhaka')), 'reason' => $gone->voucher?->reversal_reason ?? '']) }}</p>@endif
    <section class="card max-w-2xl">@include('depreciation::disposals._facts', ['gain' => $gone->gain_paisa, 'facts' => array_filter(['cost' => $gone->cost_paisa, 'lost' => $gone->depreciation_paisa]) + ['left' => $gone->cost_paisa - $gone->depreciation_paisa] + ($sold ? ['price' => $gone->price_paisa] + array_filter(['received' => $gone->received_paisa, 'due' => $gone->price_paisa - $gone->received_paisa]) : [])])
        @if ($gone->reason)<p class="mt-2 text-sm text-gray-700">{{ $gone->reason }}</p>@endif</section>
    @if (! $gone->isUndone() && Access::allows('core.asset.depreciation.post'))@include('depreciation::partials.undo', ['url' => route('panel.depreciation.disposals.undo', $gone), 'label' => __('depreciation.sell.undo'), 'help' => __('depreciation.sell.undo_help')])@endif
</x-layouts.panel>
