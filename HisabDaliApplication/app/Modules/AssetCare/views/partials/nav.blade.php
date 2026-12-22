{{-- M33.03, M33.04 Links between the pages. Needs $at. Added by hand (batch 21). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'title' => Access::allows('core.asset.service.view') ? 'panel.asset_services.index' : null, 'readings_title' => Access::allows('core.asset.service.view') ? 'panel.asset_services.readings' : null,
        'holders.title' => Access::allows('core.asset.holder.view') ? 'panel.asset_holders.index' : null,
    ]);
@endphp
<div class="mb-4 flex flex-wrap gap-x-4 gap-y-1 text-sm print:hidden">
    @foreach ($links as $key => $route)
        @if ($key === $at)<span class="font-semibold text-gray-900" aria-current="page">{{ __('asset_care.'.$key) }}</span>@else<a href="{{ route($route) }}" class="btn-link !px-0">{{ __('asset_care.'.$key) }}</a>@endif
    @endforeach
</div>
