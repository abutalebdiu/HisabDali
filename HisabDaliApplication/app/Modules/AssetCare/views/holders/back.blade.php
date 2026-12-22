{{-- M33.04 Take an asset back. Needs $row, $kind, $meter. Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Holders; @endphp
<x-layouts.panel :title="__('asset_care.holders.take_back')">
    <a href="{{ route('panel.asset_holders.asset', $row->asset_id) }}" class="btn-link !px-0">← {{ $row->asset->label() }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('asset_care.holders.take_back') }}: {{ $row->asset->label() }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $row->personName() }} · {{ __('asset_care.holders.'.($row->from_at->isFuture() ? 'from_later' : 'since'), ['time' => Holders::time($row->from_at)]) }}</p>
    <form method="POST" action="{{ route('panel.asset_holders.back', $row) }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">@include('asset_care::holders._facts')</div>
        <button type="submit" class="btn-primary">{{ __('asset_care.holders.take_back') }}</button>
    </form>
</x-layouts.panel>
