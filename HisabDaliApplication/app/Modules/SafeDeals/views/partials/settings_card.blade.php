{{-- M80.18 On /admin/settings/ads: whether safe deals are on, and the way to their own page. Added by hand (batch 48). --}}
@php use App\Modules\SafeDeals\Support\SafeDealGate; $on = SafeDealGate::open(); @endphp
<section id="safe_deals" class="card mb-4 max-w-3xl scroll-mt-4 text-sm">
    <h2 class="text-base font-semibold">{{ __('safe_deals_admin.title') }} @include('safe_deals::partials.on', ['on' => $on])</h2>
    <p class="mt-1 text-gray-600">{{ __('safe_deals_admin.settings.card') }}</p>
    <p class="mt-2"><a href="{{ route('admin.safe_deals.settings') }}" class="text-indigo-700 hover:underline">{{ __('safe_deals_admin.settings.title') }}</a> · <a href="{{ route('admin.safe_deals.gate') }}" class="text-indigo-700 hover:underline">{{ __('safe_deals_admin.gate.title') }}</a></p>
</section>
