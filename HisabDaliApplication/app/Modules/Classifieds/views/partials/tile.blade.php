{{-- M80.04 One tile of a list from AdCatalog: a real ad, a vehicle of the shop, or a sample. Needs $tile. Added by hand (batch 20). --}}
@switch ($tile['from'])
    @case('ad') @include('classifieds::partials.card', ['ad' => $tile['ad']]) @break
    @case('shop') @include('classifieds::partials.shop_vehicle', ['product' => $tile['product']]) @break
    @default @include('site.partials.ad-card', ['ad' => $tile['sample']])
@endswitch
