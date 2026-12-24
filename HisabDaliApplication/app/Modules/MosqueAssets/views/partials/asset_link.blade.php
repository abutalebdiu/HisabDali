{{-- M48.07 On the page of an asset of M33, in a mosque: the way to what the mosque wrote beside it. Needs $asset. Added by hand (batch 30). --}}
@if (in_array('M48', \App\Support\Fields\CustomFields::modulesOn(\App\Support\Access\CurrentBusiness::get()), true) && ! in_array($asset->asset_type, ['animal', 'animal_group'], true))
    @allowed('community.mosque.asset.view')<p class="mt-3 text-sm"><a href="{{ route('panel.mosque_assets.show', $asset) }}" class="btn-link !px-0">{{ __('mosque_assets.link') }}</a></p>@endallowed
@endif
