{{-- M80.12 On the page of an ad: the page of the shop, while its package has one. Needs $ad with its business. Added by hand (batch 22). --}}
@if ($shopUrl = \App\Modules\AdPackages\Support\AdShops::urlOf($ad))<li><a href="{{ $shopUrl }}" class="font-medium text-violet-700 hover:underline">{{ __('ad_package.site.link', ['name' => $ad->business->name]) }}</a></li>@endif
