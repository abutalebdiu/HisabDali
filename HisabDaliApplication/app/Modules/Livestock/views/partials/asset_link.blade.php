{{-- M30.02 From the asset's page to the animal's. Needs $asset; shows nothing for other assets or while M30 is off. Added by hand (batch 25). --}}
@if (in_array($asset->asset_type, \App\Modules\Livestock\Models\LivestockUnit::ASSET_TYPES, true) && \App\Support\Access\Access::allows('agri.livestock.unit.view') && \App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M30'))
    @php $animalUnit = \App\Modules\Livestock\Models\LivestockUnit::query()->where('asset_id', $asset->getKey())->first(); @endphp
    @if ($animalUnit)<a href="{{ route('panel.livestock.show', $animalUnit) }}" class="btn-secondary mt-3">{{ __('livestock.unit_page') }}</a>@endif
@endif
