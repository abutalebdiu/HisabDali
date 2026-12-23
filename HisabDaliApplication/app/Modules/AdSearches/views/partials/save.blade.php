{{-- M80.15 On a list of ads: keep this very search and hear of new ones. Needs $filters (AdFilters). Added by hand (batch 24). --}}
@php use App\Modules\AdSearches\Support\AdSearches; @endphp
@if (AdSearches::mayKeep($filters))
    <a href="{{ route('account.ad_searches.create', array_filter(['in' => $filters->category?->key]) + AdSearches::address($filters)) }}" rel="nofollow" class="btn-secondary h-10">@include('site.partials.icon', ['name' => 'bell', 'class' => 'h-4 w-4']) {{ __('ad_search.button') }}</a>
@endif
