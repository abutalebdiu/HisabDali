{{-- M33.04 The hand-over slip on paper (A4), with empty lines to sign on. Needs $row, $business. Added by hand (batch 21). --}}
@php
    use App\Modules\AssetCare\Support\Holders; use App\Modules\AssetCare\Support\Words; use App\Support\Display;
    $mobile = $row->party_id !== null ? $row->party?->mobile : $row->membership?->mobile;
    $mobile = $mobile && str_starts_with($mobile, '+88') ? substr($mobile, 3) : $mobile;
    $facts = array_filter([
        'asset' => $row->asset->label(), 'type' => $row->asset->typeLabel(), 'to' => $row->personName(), 'mobile' => $mobile ? Display::digits($mobile) : null, 'given' => Holders::time($row->from_at),
        'state' => $row->state_given ? __('asset_care.asset_states.'.$row->state_given) : null, 'meter' => $row->value_given !== null ? Words::run($row->value_given, $row->run_kind) : null, 'note' => $row->note_given,
    ]);
    $back = $row->isOpen() ? [] : array_filter(['back' => Holders::time($row->to_at), 'state' => $row->state_back ? __('asset_care.asset_states.'.$row->state_back) : null, 'meter' => $row->value_back !== null ? Words::run($row->value_back, $row->run_kind) : null, 'note' => $row->note_back]);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('asset_care.slip.title').' · '.$row->asset->label(), 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 text-sm print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.asset_holders.asset', $row->asset_id) }}" class="btn-link !px-0">← {{ $row->asset->label() }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('asset_care.slip.print') }}</button></div>
        <header class="mb-4 border-b border-gray-300 pb-2 text-center"><p class="text-lg font-semibold">{{ $business->name }}</p><h1 class="text-base font-semibold">{{ __('asset_care.slip.title') }}</h1><p class="text-xs text-gray-600">{{ __('asset_care.slip.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        <dl class="grid grid-cols-[9rem_1fr] gap-x-4 gap-y-2">@foreach ($facts as $key => $value)<dt class="text-gray-600">{{ __('asset_care.slip.'.$key) }}</dt><dd class="font-medium">{{ $value }}</dd>@endforeach</dl>
        <p class="mt-6">{{ __('asset_care.slip.text') }}</p>
        <div class="mt-16 grid grid-cols-3 gap-6 text-center text-xs">@foreach (['sign_giver', 'sign_taker', 'sign_witness'] as $sign)<p class="border-t border-gray-500 pt-1">{{ __('asset_care.slip.'.$sign) }}</p>@endforeach</div>
        @if ($back !== [])
            <dl class="mt-10 grid grid-cols-[9rem_1fr] gap-x-4 gap-y-2 border-t border-dashed border-gray-400 pt-4">@foreach ($back as $key => $value)<dt class="text-gray-600">{{ __('asset_care.slip.'.$key) }}</dt><dd class="font-medium">{{ $value }}</dd>@endforeach</dl>
        @else<div class="mt-10 border-t border-dashed border-gray-400 pt-4"><p class="text-gray-600">{{ __('asset_care.slip.back') }}: ........................................</p></div>@endif
        <p class="mt-16 w-1/3 border-t border-gray-500 pt-1 text-center text-xs">{{ __('asset_care.slip.sign_back') }}</p>
    </main>
</body>
</html>
