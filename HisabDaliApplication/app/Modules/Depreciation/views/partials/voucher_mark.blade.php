{{-- M33.05 On the page of a voucher: the asset or the period it is about. Needs $voucher. Added by hand (batch 25). --}}
@allowed('core.asset.depreciation.view')
@php
    $depLink = match ($voucher->voucher_type) {
        'depreciation' => ($r = \App\Modules\Depreciation\Models\DepreciationRun::query()->where('voucher_id', $voucher->getKey())->first()) ? [route('panel.depreciation.runs.show', $r), \App\Modules\Depreciation\Support\Runs::label($r->period_kind, $r->starts_on->toDateString(), $r->ends_on->toDateString())] : null,
        'asset_disposal' => ($r = \App\Modules\Depreciation\Models\AssetDisposal::query()->where('voucher_id', $voucher->getKey())->with('asset')->first()) ? [route('panel.depreciation.disposals.show', $r), $r->asset->label()] : null,
        default => ($r = \App\Modules\Depreciation\Models\AssetBook::query()->whereKey($voucher->metaValue('asset_book_id'))->with('asset')->first()) ? [route('panel.depreciation.books.show', $r), $r->asset->label()] : null,
    };
@endphp
@if ($depLink)<p class="mb-4 text-sm"><a href="{{ $depLink[0] }}" class="btn-link !px-0">{{ __('depreciation.asset.of_voucher', ['name' => $depLink[1]]) }}</a></p>@endif
@endallowed
