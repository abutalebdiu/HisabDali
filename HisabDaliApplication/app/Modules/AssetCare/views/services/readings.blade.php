{{-- M33.03 Km and hours of assets (/panel/asset_services/readings). Needs $assets, $asset, $meters, $kind, $readings. Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Words; use App\Support\Access\Access; use App\Support\Display; $records = Access::allows('core.asset.service.record'); @endphp
<x-layouts.panel :title="__('asset_care.readings_title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('asset_care.readings_title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('asset_care.readings_intro') }}</p>
    @include('asset_care::partials.nav', ['at' => 'readings_title'])
    @foreach (['reading', 'asset_id', 'kind'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach

    @if ($assets === [])<p class="card text-sm text-gray-600">{{ __('asset_care.no_assets') }}</p>
    @else
        <form method="GET" action="{{ route('panel.asset_services.readings') }}" class="mb-4 flex gap-2">
            <label for="asset" class="sr-only">{{ __('asset_care.fields.asset_id') }}</label>
            <select id="asset" name="asset" class="input max-w-xs"><option value="">{{ __('asset_care.all_assets') }}</option>@foreach ($assets as $id => $label)<option value="{{ $id }}" @selected((string) $asset?->getKey() === (string) $id)>{{ $label }}</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('asset_care.show') }}</button>
        </form>
    @endif

    @if ($asset)
        <section class="card mb-4 max-w-3xl" aria-labelledby="write-title">
            <h2 id="write-title" class="font-semibold">{{ $asset->label() }}</h2>
            <div class="mb-3">@include('asset_care::partials.meter')</div>
            @if ($records)@include('asset_care::partials.reading_form', ['from' => 'readings', 'service' => null, 'full' => true])@endif
        </section>
    @endif

    @if ($readings->isEmpty())<p class="card text-sm text-gray-600">{{ __('asset_care.reading.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !py-1">
            @foreach ($readings as $reading)
                <li @class(['py-2.5 text-sm', 'opacity-60' => $reading->cancelled_at])>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0"><span class="font-medium">{{ Display::date($reading->read_on) }}</span>@unless ($asset) · <a href="{{ route('panel.asset_services.readings', ['asset' => $reading->asset_id]) }}" class="hover:underline">{{ $reading->asset->label() }}</a>@endunless
                            <span class="block text-xs text-gray-500">{{ implode(' · ', array_filter([__('asset_care.reading.sources.'.$reading->source), $reading->new_meter ? __('asset_care.reading.new_meter').': '.$reading->reason : null, $reading->creator?->name])) }}</span>
                            @if ($reading->cancelled_at)<span class="block text-xs text-red-700">{{ __('asset_care.reading.cancelled', ['reason' => $reading->cancel_reason]) }}</span>@endif</div>
                        <span @class(['shrink-0 font-semibold', 'line-through' => $reading->cancelled_at])>{{ Words::run($reading->value, $reading->kind) }}</span>
                    </div>
                    @if ($records && ! $reading->cancelled_at && $reading->source !== 'service')
                        <details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ __('asset_care.actions.remove') }}</summary>
                            <form method="POST" action="{{ route('panel.asset_services.readings.cancel', $reading) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf
                                <div class="min-w-[12rem] flex-1"><x-form.text name="reason" :id="'cancel_'.$reading->getKey()" :label="__('asset_care.fields.reason')" maxlength="200" required :help="__('asset_care.help.cancel_reading')" /></div>
                                <button type="submit" class="btn-secondary">{{ __('asset_care.actions.remove') }}</button>
                            </form></details>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $readings->links() }}</div>
    @endif
</x-layouts.panel>
